<?php

declare(strict_types=1);

namespace App\Services;

use App\Enums\CashRegisterShiftStatus;
use App\Enums\PaymentMethod;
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

/** @phpstan-type ReceiptAmountEvidence array{applied: BigDecimal, received: BigDecimal, precision: int} */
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
            if ($receipt->annulment()->exists()) {
                throw new InvalidArgumentException('This payment has already been annulled.');
            }
            if ($receipt->supersededByReplacement()->exists() || $receipt->introducedByReplacement()->exists()) {
                throw new InvalidArgumentException('A payment in an amount replacement chain cannot be reassigned.');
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
            if (! in_array($destination->status, self::ELIGIBLE_SALES, true) || $destination->hasAnnulledPosPayment()
                || ! $this->acceptsReceipt($destination->exactOutstandingBalance(), $evidence)) {
                throw ValidationException::withMessages(['target_sales_order_id' => 'The target sale cannot receive this application.']);
            }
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

    /**
     * @return array{
     *     reassignable_receipt_ids: list<int>,
     *     receipt_reassignment_targets: list<array{receipt_id: int, targets: list<array{id: int, exact_outstanding_balance: string}>}>
     * }
     */
    public function reassignmentOptions(User $actor, SalesOrder $sale): array
    {
        $options = ['reassignable_receipt_ids' => [], 'receipt_reassignment_targets' => []];
        if (! self::authorized($actor) || $sale->customer_id === null || ! in_array($sale->status, self::ELIGIBLE_SALES, true)) {
            return $options;
        }
        $visibleSales = $this->scope->sales($actor);
        if (! (clone $visibleSales)->whereKey($sale->id)->exists()) {
            return $options;
        }

        $receipts = $sale->payments()->whereDoesntHave('reassignment')->whereDoesntHave('annulment')
            ->whereDoesntHave('supersededByReplacement')->whereDoesntHave('introducedByReplacement')->whereIn('receiving_store_id', $this->scope->storeIds($actor))
            ->whereIn('cash_register_shift_id', $this->shifts->visibleShifts($actor)->select('cash_register_shifts.id'))
            ->with(['cashRegisterShift.register', 'collectionReceipt'])->orderBy('id')->get();
        $evidenceByReceipt = [];
        foreach ($receipts as $receipt) {
            try {
                $evidenceByReceipt[$receipt->id] = $this->originalAmountEvidence($receipt, $receipt->cashRegisterShift);
            } catch (InvalidArgumentException) {
                continue;
            }
        }
        if ($evidenceByReceipt === []) {
            return $options;
        }

        $balances = [];
        $candidates = $visibleSales->whereKeyNot($sale->id)->where('customer_id', $sale->customer_id)
            ->whereIn('status', self::ELIGIBLE_SALES)->orderBy('id')
            ->with(['payments.reassignment', 'payments.annulment', 'incomingReceiptReassignments.receipt'])->get(['id', 'status', 'total', 'origin']);
        foreach ($candidates as $candidate) {
            if (! $candidate->hasAnnulledPosPayment()) {
                $balances[$candidate->id] = $candidate->exactOutstandingBalance();
            }
        }
        foreach ($evidenceByReceipt as $receiptId => $evidence) {
            $targets = [];
            foreach ($balances as $targetId => $balance) {
                if ($this->acceptsReceipt($balance, $evidence)) {
                    $targets[] = ['id' => $targetId, 'exact_outstanding_balance' => $balance->toString()];
                }
            }
            $options['reassignable_receipt_ids'][] = $receiptId;
            $options['receipt_reassignment_targets'][] = ['receipt_id' => $receiptId, 'targets' => $targets];
        }

        return $options;
    }

    public function updateFinancialPosition(SalesOrder $sale, BigDecimal $applied, bool $preserveCommercialHistory = false): void
    {
        $status = $applied->isZero() ? SalesOrderPaymentStatus::PENDING : SalesOrderPaymentStatus::PARTIALLY_PAID;
        if ($sale->total !== null && $applied->isEqualTo($sale->total)) {
            $status = SalesOrderPaymentStatus::PAID;
        }
        $updates = ['payment_status' => $status];
        if ($status === SalesOrderPaymentStatus::PAID && ! $preserveCommercialHistory) {
            if ($sale->paid_at === null) {
                $updates['paid_at'] = now();
            }
            if ($sale->status === SalesOrderStatus::FULFILLED) {
                $updates += ['status' => SalesOrderStatus::COMPLETED, 'completed_at' => $sale->completed_at ?? now()];
            }
        }
        $sale->update($updates);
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
        return array_values($query->with('receipt.collectionReceipt')->orderBy('id')->get()->map($this->historyEntry(...))->all());
    }

    /** @return array<string, mixed> */
    private function historyEntry(ReceiptReassignment $correction): array
    {
        $receipt = $correction->receipt;
        $registration = $receipt?->collectionReceipt?->registered_at;

        return [
            'receipt_id' => $correction->receipt_id,
            'receipt' => $receipt === null ? null : [
                'collector_id' => $receipt->user_id,
                'effective_business_date' => $receipt->effective_business_date,
                'registered_at' => ($registration ?? $receipt->created_at)?->toISOString(),
                'effective_at' => $receipt->effective_at?->toISOString(),
            ],
            'original' => ['sales_order_id' => $correction->source_sales_order_id, 'status' => 'annulled'],
            'replacement' => ['sales_order_id' => $correction->target_sales_order_id, 'status' => 'active', 'applied_amount' => $receipt?->amount],
            'actor_id' => $correction->actor_id,
            'reason' => $correction->reason,
            'registered_at' => $correction->created_at->toISOString(),
        ];
    }

    /** @return ReceiptAmountEvidence */
    private function originalAmountEvidence(SalesOrderPayment $receipt, ?CashRegisterShift $shift): array
    {
        $effective = $receipt->effective_at;
        $precision = $receipt->monetary_precision;
        if ($shift === null || $shift->status === CashRegisterShiftStatus::OPEN || $shift->opened_at === null || $shift->closed_at === null
            || $receipt->effective_business_date === null || $receipt->receiving_store_id === null
            || $precision === null || $precision < MonetaryPrecisionService::MIN_PRECISION || $precision > MonetaryPrecisionService::MAX_PRECISION
            || $receipt->amount === null || $receipt->received_amount === null || $receipt->settlement_rounding === null || $receipt->excess_amount === null) {
            throw new InvalidArgumentException('The receipt does not have the original evidence required for reassignment.');
        }
        $qr = $receipt->payment_method === PaymentMethod::QR;
        $linked = ($qr || ($receipt->payment_method === PaymentMethod::CASH && $effective === null))
            ? $receipt->collectionReceipt : null;
        if ($linked !== null) {
            $registered = $linked->registered_at;
            $confirmationValid = $qr ? $linked->confirmed_at !== null && $registered->eq($linked->confirmed_at)
                : $linked->confirmed_at === null;
            // The shift lock orders registration and close, but closed_at only preserves whole seconds.
            if ($linked->payment_method !== $receipt->payment_method || $linked->sales_order_id !== $receipt->sales_order_id
                || $linked->user_id !== $receipt->user_id || $linked->user_id !== $shift->user_id
                || $linked->cash_register_shift_id !== $shift->id || $linked->receiving_store_id !== $receipt->receiving_store_id
                || $linked->receiving_store_id !== $shift->register?->store_id || ! $confirmationValid
                || $registered->lt($shift->opened_at) || $registered->startOfSecond()->gt($shift->closed_at)
                || $effective?->toISOString() !== $linked->effective_at?->toISOString() || $effective?->gt($registered) === true
                || $linked->effective_business_date !== $receipt->effective_business_date
                || $linked->monetary_precision !== $precision || $linked->received_amount !== $receipt->received_amount
                || $linked->settlement_rounding !== $receipt->settlement_rounding || $linked->excess_amount !== $receipt->excess_amount) {
                throw new InvalidArgumentException('The receipt does not have the original evidence required for reassignment.');
            }
        } elseif ($qr || $effective === null || $effective->lt($shift->opened_at) || $effective->gt($shift->closed_at)) {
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

    /** @param ReceiptAmountEvidence $evidence */
    private function acceptsReceipt(BigDecimal $balance, array $evidence): bool
    {
        if ($balance->isLessThan($evidence['applied'])) {
            return false;
        }
        $split = $this->money->splitCollection($balance, $evidence['received'], $evidence['precision']);

        return $split['applied']->isEqualTo($evidence['applied']) && $split['excess']->isZero();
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
}
