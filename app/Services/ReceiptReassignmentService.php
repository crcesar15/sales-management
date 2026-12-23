<?php

declare(strict_types=1);

namespace App\Services;

use App\Enums\CashRegisterShiftStatus;
use App\Enums\PermissionsEnum;
use App\Enums\SalesOrderPaymentStatus;
use App\Enums\SalesOrderStatus;
use App\Models\CashRegisterShift;
use App\Models\CustomerReceivableEntry;
use App\Models\ReceiptReassignment;
use App\Models\SalesOrder;
use App\Models\SalesOrderPayment;
use App\Models\User;
use Brick\Math\BigDecimal;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;

final class ReceiptReassignmentService
{
    private const ELIGIBLE_SALES = [SalesOrderStatus::VALIDATED, SalesOrderStatus::FULFILLED, SalesOrderStatus::COMPLETED];

    public function __construct(
        private readonly BusinessClock $clock,
        private readonly ReportingScopeService $scope,
        private readonly ShiftAccessService $shifts,
        private readonly MonetaryPrecisionService $money,
    ) {}

    public static function authorized(User $actor): bool
    {
        return $actor->can(PermissionsEnum::SALES_VIEW->value)
            && $actor->can(PermissionsEnum::SALES_MANAGE->value)
            && $actor->can(PermissionsEnum::SALES_CORRECT_RECEIPT->value);
    }

    public function reassign(User $actor, SalesOrder $source, int $receiptId, int $targetId, string $reason): void
    {
        abort_unless(self::authorized($actor), 403);
        DB::transaction(function () use ($actor, $source, $receiptId, $targetId, $reason): void {
            // Receipt writers share the business clock lock. Then lock sales in ID order, then the receipt.
            $this->clock->lock();
            $sales = SalesOrder::query()->whereKey([$source->id, $targetId])->orderBy('id')->lockForUpdate()->get()->keyBy('id');
            $original = $sales->get($source->id) ?? abort(404);
            $destination = $sales->get($targetId) ?? abort(403);
            $this->scope->assertSale($actor, $original);
            $this->scope->assertSale($actor, $destination);
            $receipt = $original->payments()->lockForUpdate()->findOrFail($receiptId);
            $shift = $receipt->cashRegisterShift;
            if ($shift !== null) {
                abort_unless($this->shifts->canViewShift($actor, $shift), 403);
            }
            if ($receipt->receiving_store_id !== null) {
                abort_unless(in_array($receipt->receiving_store_id, $this->scope->storeIds($actor), true), 403);
            }
            if ($receipt->reassignment()->exists()) {
                throw new InvalidArgumentException('This receipt has already been reassigned.');
            }
            if ($original->id === $destination->id) {
                throw ValidationException::withMessages(['target_sales_order_id' => 'Select a different sale.']);
            }
            if ($original->customer_id === null || $original->customer_id !== $destination->customer_id) {
                throw ValidationException::withMessages(['target_sales_order_id' => 'Both sales must belong to the same identified customer.']);
            }

            $evidence = $this->originalAmountEvidence($receipt, $shift);
            $applied = $evidence['applied'];
            if (! in_array($original->status, self::ELIGIBLE_SALES, true)) {
                throw new InvalidArgumentException('This sale cannot have its receipt reassigned.');
            }
            $this->assertTargetAcceptsReceipt($destination, $evidence);
            $sourceApplied = $original->exactAppliedAmount()->minus($applied);
            $targetApplied = $destination->exactAppliedAmount()->plus($applied);

            $correction = ReceiptReassignment::create([
                'receipt_id' => $receipt->id,
                'source_sales_order_id' => $original->id,
                'target_sales_order_id' => $destination->id,
                'actor_id' => $actor->id,
                'reason' => $reason,
            ]);

            // A pre-handover balance is not a delivered receivable. Only add ledger entries for delivered sales.
            $this->postReceivable($original, $correction, $applied, 'charge');
            $this->postReceivable($destination, $correction, $applied, 'payment');
            $this->updateFinancialPosition($original, $sourceApplied);
            $this->updateFinancialPosition($destination, $targetApplied);
        });
    }

    /** @return list<array<string, mixed>> */
    public function saleHistory(User $actor, SalesOrder $sale): array
    {
        return $this->history($this->visibleHistory($actor)->where(function (Builder $query) use ($sale): void {
            $query->where('source_sales_order_id', $sale->id)->orWhere('target_sales_order_id', $sale->id);
        }));
    }

    /** @return list<array<string, mixed>> */
    public function shiftHistory(User $actor, CashRegisterShift $shift): array
    {
        return $this->history($this->visibleHistory($actor)
            ->whereHas('receipt', fn (Builder $query) => $query->where('cash_register_shift_id', $shift->id)));
    }

    /** @return array<string, int> */
    public function auditReferences(User $actor, int $id): array
    {
        $correction = $this->visibleHistory($actor)->find($id);

        return $correction === null ? [] : [
            'receipt_id' => $correction->receipt_id,
            'source_sales_order_id' => $correction->source_sales_order_id,
            'target_sales_order_id' => $correction->target_sales_order_id,
        ];
    }

    /** @return list<int> */
    public function reassignableReceiptIds(User $actor, SalesOrder $sale): array
    {
        if (! self::authorized($actor) || $sale->customer_id === null || ! in_array($sale->status, self::ELIGIBLE_SALES, true)
            || ! $this->scope->sales($actor)->whereKey($sale->id)->exists()) {
            return [];
        }

        $stores = $this->scope->storeIds($actor);

        $receipts = $sale->payments()->whereDoesntHave('reassignment')->whereIn('receiving_store_id', $stores)
            ->whereIn('cash_register_shift_id', $this->shifts->visibleShifts($actor)->select('cash_register_shifts.id'))
            ->with('cashRegisterShift')->get()->filter(function (SalesOrderPayment $receipt): bool {
                try {
                    $this->originalAmountEvidence($receipt, $receipt->cashRegisterShift);

                    return true;
                } catch (InvalidArgumentException) {
                    return false;
                }
            });

        return array_values($receipts->map(fn (SalesOrderPayment $receipt): int => $receipt->id)->all());
    }

    /** @return Builder<ReceiptReassignment> */
    private function visibleHistory(User $actor): Builder
    {
        $query = ReceiptReassignment::query();
        if (! $actor->can(PermissionsEnum::SALES_VIEW->value) || ! $actor->can(PermissionsEnum::SHIFTS_VIEW->value)) {
            return $query->whereKey([]);
        }

        $sales = $this->scope->sales($actor)->select('sales_orders.id');
        $shifts = $this->shifts->visibleShifts($actor)->select('cash_register_shifts.id');
        $stores = $this->scope->storeIds($actor);

        return $query->whereIn('source_sales_order_id', $sales)->whereIn('target_sales_order_id', $sales)
            ->whereHas('receipt', fn (Builder $query) => $query->whereIn('receiving_store_id', $stores)->whereIn('cash_register_shift_id', $shifts));
    }

    /**
     * @param  Builder<ReceiptReassignment>  $query
     * @return list<array<string, mixed>>
     */
    private function history(Builder $query): array
    {
        return array_values($query->with('receipt')->orderBy('id')->get()->map($this->historyEntry(...))->all());
    }

    /** @return array<string, mixed> */
    private function historyEntry(ReceiptReassignment $correction): array
    {
        return [
            'receipt_id' => $correction->receipt_id,
            'original' => ['sales_order_id' => $correction->source_sales_order_id, 'status' => 'annulled'],
            'replacement' => ['sales_order_id' => $correction->target_sales_order_id, 'status' => 'active', 'applied_amount' => $correction->receipt?->amount],
            'actor_id' => $correction->actor_id,
            'reason' => $correction->reason,
            'registered_at' => $correction->created_at->toISOString(),
        ];
    }

    /** @return array{applied: BigDecimal, received: BigDecimal, precision: int} */
    private function originalAmountEvidence(SalesOrderPayment $receipt, ?CashRegisterShift $shift): array
    {
        $effective = $receipt->effective_at;
        $precision = $receipt->monetary_precision;
        if ($shift === null || $shift->status === CashRegisterShiftStatus::OPEN || $shift->opened_at === null || $shift->closed_at === null
            || $effective === null || $effective->lt($shift->opened_at) || $effective->gt($shift->closed_at)
            || $receipt->effective_business_date === null || $receipt->receiving_store_id === null
            || $precision === null || $precision < MonetaryPrecisionService::MIN_PRECISION || $precision > MonetaryPrecisionService::MAX_PRECISION
            || $receipt->amount === null || $receipt->received_amount === null || $receipt->settlement_rounding === null || $receipt->excess_amount === null) {
            throw new InvalidArgumentException('The receipt does not have the original evidence required for reassignment.');
        }
        $applied = BigDecimal::of($receipt->amount);
        $received = BigDecimal::of($receipt->received_amount);
        $rounding = BigDecimal::of($receipt->settlement_rounding);
        if (! $applied->isPositive() || $received->strippedOfTrailingZeros()->getScale() > $precision || $rounding->isNegative()
            || ! BigDecimal::of($receipt->excess_amount)->isZero() || ! $applied->plus($rounding)->isEqualTo($received)) {
            throw new InvalidArgumentException('The receipt does not have the original evidence required for reassignment.');
        }

        return ['applied' => $applied, 'received' => $received, 'precision' => $precision];
    }

    /** @param array{applied: BigDecimal, received: BigDecimal, precision: int} $evidence */
    private function assertTargetAcceptsReceipt(SalesOrder $target, array $evidence): void
    {
        $balance = $target->exactOutstandingBalance();
        if (! in_array($target->status, self::ELIGIBLE_SALES, true) || $balance->isLessThan($evidence['applied'])) {
            throw ValidationException::withMessages(['target_sales_order_id' => 'The target sale cannot receive this application.']);
        }
        $split = $this->money->splitCollection($balance, $evidence['received'], $evidence['precision']);
        if (! $split['applied']->isEqualTo($evidence['applied']) || ! $split['excess']->isZero()) {
            throw ValidationException::withMessages(['target_sales_order_id' => 'The target sale cannot receive this application.']);
        }
    }

    private function postReceivable(SalesOrder $sale, ReceiptReassignment $correction, BigDecimal $amount, string $type): void
    {
        if (! in_array($sale->status, [SalesOrderStatus::FULFILLED, SalesOrderStatus::COMPLETED], true)) {
            return;
        }
        CustomerReceivableEntry::create([
            'customer_id' => $sale->customer_id,
            'sales_order_id' => $sale->id,
            'sales_order_payment_id' => $correction->receipt_id,
            'receipt_reassignment_id' => $correction->id,
            'user_id' => $correction->actor_id,
            'type' => $type,
            'amount' => $amount,
        ]);
    }

    private function updateFinancialPosition(SalesOrder $sale, BigDecimal $applied): void
    {
        $status = $applied->isZero() ? SalesOrderPaymentStatus::PENDING : SalesOrderPaymentStatus::PARTIALLY_PAID;
        if ($sale->total !== null && $applied->isEqualTo($sale->total)) {
            $status = SalesOrderPaymentStatus::PAID;
        }
        $updates = ['payment_status' => $status];
        if ($status === SalesOrderPaymentStatus::PAID) {
            if ($sale->paid_at === null) {
                $updates['paid_at'] = now();
            }
            if ($sale->status === SalesOrderStatus::FULFILLED) {
                $updates += ['status' => SalesOrderStatus::COMPLETED, 'completed_at' => $sale->completed_at ?? now()];
            }
        }
        $sale->update($updates);
    }
}
