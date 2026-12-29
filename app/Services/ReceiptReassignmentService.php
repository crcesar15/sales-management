<?php

declare(strict_types=1);

namespace App\Services;

use App\Enums\CashRegisterShiftStatus;
use App\Enums\PaymentMethod;
use App\Enums\PermissionsEnum;
use App\Enums\SalesOrderOrigin;
use App\Enums\SalesOrderPaymentStatus;
use App\Enums\SalesOrderStatus;
use App\Models\CashRegisterShift;
use App\Models\CustomerReceivableEntry;
use App\Models\ReceiptReassignment;
use App\Models\SalesOrder;
use App\Models\SalesOrderPayment;
use App\Models\SalesReceipt;
use App\Models\User;
use Brick\Math\BigDecimal;
use Carbon\CarbonImmutable;
use DateTimeImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;

/** @phpstan-type ReceiptAmountEvidence array{applied: BigDecimal, received: BigDecimal, precision: int} */
final class ReceiptReassignmentService
{
    private const ELIGIBLE_SALES = [SalesOrderStatus::VALIDATED, SalesOrderStatus::FULFILLED, SalesOrderStatus::COMPLETED];

    private const MISSING_EVIDENCE = 'The receipt does not have the original evidence required for reassignment.';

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
            $this->assertUncorrectedPayment($receipt);
            $this->assertSameCustomer($original, $destination);

            $evidence = $this->originalAmountEvidence($receipt, $shift);
            if (! in_array($original->status, self::ELIGIBLE_SALES, true)) {
                throw new InvalidArgumentException('This sale cannot have its receipt reassigned.');
            }
            if (! in_array($destination->status, self::ELIGIBLE_SALES, true) || $destination->hasAnnulledPosPayment()
                || ! $this->acceptsReceipt($destination->exactOutstandingBalance(), $evidence)) {
                throw ValidationException::withMessages(['target_sales_order_id' => 'The target sale cannot receive this application.']);
            }
            $this->applyReassignment($actor, $original, $destination, $receipt, $reason, $evidence['applied']);
        });
    }

    public function reassignOpen(User $actor, SalesOrder $source, int $receiptId, int $targetId, string $reason): void
    {
        // Discover only the lock coordinates outside the transaction; never authorize or post from this read.
        $coordinates = $source->payments()->findOrFail($receiptId);
        $reason = mb_trim($reason);
        if ($reason === '') {
            throw ValidationException::withMessages(['reason' => 'The reason field is required.']);
        }

        DB::transaction(function () use ($actor, $source, $coordinates, $targetId, $reason): void {
            $this->clock->lock();
            $shift = $coordinates->cash_register_shift_id === null ? null
                : CashRegisterShift::query()->lockForUpdate()->find($coordinates->cash_register_shift_id);
            $sales = SalesOrder::query()->whereKey([$source->id, $targetId])->orderBy('id')->lockForUpdate()->get()->keyBy('id');
            $original = $sales->get($source->id) ?? abort(404);
            $destination = $sales->get($targetId) ?? abort(403);
            $payment = $original->payments()->lockForUpdate()->findOrFail($coordinates->id);
            $physical = $payment->collectionReceipt()->lockForUpdate()->first();

            $current = User::query()->find($actor->id);
            abort_unless($current !== null && $current->status === 'active'
                && $current->admin_password_generation === $actor->admin_password_generation, 401);
            $this->assertOpenAccess($current, $original, $destination, $shift, $payment, $physical);
            if ($shift === null || $physical === null || $payment->cash_register_shift_id !== $shift->id
                || $physical->cash_register_shift_id !== $shift->id || $physical->sales_order_id !== $original->id
                || $physical->receiving_store_id !== $payment->receiving_store_id || $payment->receiving_store_id !== $shift->register?->store_id
                || $physical->user_id !== $payment->user_id || $payment->user_id !== $shift->user_id
                || $physical->payment_method !== $payment->payment_method) {
                throw new InvalidArgumentException(self::MISSING_EVIDENCE);
            }

            $prior = $payment->reassignment()->first();
            if ($prior !== null) {
                if ($prior->actor_id === $current->id && $prior->source_sales_order_id === $original->id
                    && $prior->target_sales_order_id === $destination->id && $prior->reason === $reason
                    && $prior->hasOpenMarker($shift->id, $physical->id)) {
                    return;
                }

                throw new InvalidArgumentException('This receipt has already been reassigned.');
            }
            if ($shift->status !== CashRegisterShiftStatus::OPEN || $shift->closed_at !== null) {
                throw new InvalidArgumentException('The receiving shift is no longer open. Review the receipt before resubmitting.');
            }

            $this->assertUncorrectedPayment($payment);
            $this->assertSameCustomer($original, $destination);
            $evidence = $this->openAmountEvidence($payment, $physical, $shift);
            if (! in_array($original->status, self::ELIGIBLE_SALES, true) || $original->origin === SalesOrderOrigin::POS
                || $original->total === null || ($sourceApplied = $original->exactAppliedAmount())->isLessThan($evidence['applied'])
                || $sourceApplied->isGreaterThan($original->total)) {
                throw new InvalidArgumentException('This sale cannot have its receipt reassigned.');
            }
            if (! in_array($destination->status, self::ELIGIBLE_SALES, true) || $destination->origin === SalesOrderOrigin::POS
                || $destination->total === null || ! $this->acceptsReceipt($destination->exactOutstandingBalance(), $evidence)) {
                throw ValidationException::withMessages(['target_sales_order_id' => 'The target sale cannot receive this application.']);
            }

            $this->applyReassignment($current, $original, $destination, $payment, $reason, $evidence['applied'], $physical);
        }, attempts: 3);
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

    private function assertOpenAccess(User $actor, SalesOrder $source, SalesOrder $target, ?CashRegisterShift $shift, SalesOrderPayment $payment, ?SalesReceipt $physical): void
    {
        // A fresh actor's DB-backed grants are authoritative, not the registrar's cached role mapping.
        $grants = $actor->getAllPermissions()->where('guard_name', 'web')->pluck('name');
        $stores = $this->scope->storeIds($actor);
        abort_unless($grants->contains(PermissionsEnum::SALES_VIEW->value)
            && $grants->contains(PermissionsEnum::SALES_MANAGE->value)
            && $grants->contains(PermissionsEnum::SALES_CORRECT_RECEIPT->value)
            && $grants->contains(PermissionsEnum::SHIFTS_VIEW->value), 403);
        foreach ([$source, $target] as $sale) {
            abort_unless(in_array($sale->store_id, $stores, true)
                && ($sale->user_id === $actor->id || $grants->contains(PermissionsEnum::SALES_VIEW_ALL->value)), 403);
        }
        if ($shift !== null) {
            abort_unless(in_array($shift->register?->store_id, $stores, true)
                && ($shift->user_id === $actor->id || $grants->contains(PermissionsEnum::SHIFTS_VIEW_ALL->value)), 403);
        }
        abort_if(($payment->receiving_store_id !== null && ! in_array($payment->receiving_store_id, $stores, true))
            || ($physical !== null && ! in_array($physical->receiving_store_id, $stores, true)), 403);
    }

    private function assertUncorrectedPayment(SalesOrderPayment $receipt): void
    {
        if ($receipt->annulment()->exists()) {
            throw new InvalidArgumentException('This payment has already been annulled.');
        }
        if ($receipt->supersededByReplacement()->exists() || $receipt->introducedByReplacement()->exists()) {
            throw new InvalidArgumentException('A payment in an amount replacement chain cannot be reassigned.');
        }
    }

    private function assertSameCustomer(SalesOrder $original, SalesOrder $destination): void
    {
        if ($original->id === $destination->id) {
            throw ValidationException::withMessages(['target_sales_order_id' => 'Select a different sale.']);
        }
        if ($original->customer_id === null || $original->customer_id !== $destination->customer_id) {
            throw ValidationException::withMessages(['target_sales_order_id' => 'Both sales must belong to the same identified customer.']);
        }
    }

    private function applyReassignment(User $actor, SalesOrder $original, SalesOrder $destination, SalesOrderPayment $receipt, string $reason, BigDecimal $applied, ?SalesReceipt $openPhysicalReceipt = null): void
    {
        $sourceBefore = $original->exactAppliedAmount();
        $targetBefore = $destination->exactAppliedAmount();
        $sourceAfter = $sourceBefore->minus($applied);
        $targetAfter = $targetBefore->plus($applied);
        $correction = new ReceiptReassignment([
            'receipt_id' => $receipt->id,
            'source_sales_order_id' => $original->id,
            'target_sales_order_id' => $destination->id,
            'actor_id' => $actor->id,
            'reason' => $reason,
        ]);
        if ($openPhysicalReceipt !== null) {
            $correction->recordOpenContext([
                'cash_register_shift_id' => $openPhysicalReceipt->cash_register_shift_id,
                'sales_receipt_id' => $openPhysicalReceipt->id,
                'source_balance_before' => $original->exactOutstandingBalance($sourceBefore)->toString(),
                'source_balance_after' => $original->exactOutstandingBalance($sourceAfter)->toString(),
                'target_balance_before' => $destination->exactOutstandingBalance($targetBefore)->toString(),
                'target_balance_after' => $destination->exactOutstandingBalance($targetAfter)->toString(),
            ]);
        }
        $correction->save();
        if ($openPhysicalReceipt !== null && ! $correction->hasOpenMarker($openPhysicalReceipt->cash_register_shift_id, $openPhysicalReceipt->id)) {
            throw new InvalidArgumentException('The open receipt reassignment could not be audited.');
        }

        // A pre-handover balance is not a delivered receivable. Only add ledger entries for delivered sales.
        $this->postReceivable($original, $correction, $applied, 'charge');
        $this->postReceivable($destination, $correction, $applied, 'payment');
        $this->updateFinancialPosition($original, $sourceAfter, preserveCommercialHistory: $openPhysicalReceipt !== null);
        $this->updateFinancialPosition($destination, $targetAfter, preserveCommercialHistory: $openPhysicalReceipt !== null);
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

        return $this->amountEvidence($receipt);
    }

    /** @return ReceiptAmountEvidence */
    private function openAmountEvidence(SalesOrderPayment $payment, SalesReceipt $physical, CashRegisterShift $shift): array
    {
        $effective = $payment->effective_at;
        $registered = $physical->registered_at;
        $cash = $payment->payment_method === PaymentMethod::CASH;
        if (! in_array($payment->payment_method, [PaymentMethod::CASH, PaymentMethod::QR], true)
            || $shift->opened_at === null
            || $registered->lt($shift->opened_at) || $registered->isFuture() || $effective?->gt($registered) === true
            || ($cash && $effective?->lt($shift->opened_at) === true)
            || ($cash ? $physical->confirmed_at !== null : $physical->confirmed_at?->eq($registered) !== true)
            || $physical->effective_at?->toISOString() !== $effective?->toISOString()
            || $physical->effective_business_date !== $payment->effective_business_date
            || $physical->monetary_precision !== $payment->monetary_precision || $physical->received_amount !== $payment->received_amount
            || $physical->settlement_rounding !== $payment->settlement_rounding || $physical->excess_amount !== $payment->excess_amount
            || $physical->reference !== $payment->reference || $physical->tendered_amount !== $payment->tendered_amount
            || $physical->documentCorrections()->exists()) {
            throw new InvalidArgumentException(self::MISSING_EVIDENCE);
        }

        $date = $payment->effective_business_date;
        $parsed = DateTimeImmutable::createFromFormat('!Y-m-d', $date);
        if ($parsed === false || $parsed->format('Y-m-d') !== $date) {
            throw new InvalidArgumentException(self::MISSING_EVIDENCE);
        }
        $transitions = $this->clock->transitions();
        $dateAt = static function (CarbonImmutable $instant) use ($shift, $transitions): ?string {
            $zone = $transitions[0]['old_timezone'] ?? $shift->business_timezone;
            foreach ($transitions as $transition) {
                if ($instant->lt($transition['effective_at'])) {
                    break;
                }
                $zone = $transition['new_timezone'];
            }

            return $zone === null ? null : $instant->setTimezone($zone)->toDateString();
        };
        $registeredDate = $dateAt($registered);
        $effectiveDate = $effective === null ? null : $dateAt($effective);
        $openingDate = $shift->business_date ?? $dateAt($shift->opened_at->toImmutable());
        if (($registeredDate !== null && $date > $registeredDate) || ($effectiveDate !== null && $date !== $effectiveDate)
            || ($cash && $effective === null && ($openingDate === null || $date < $openingDate))) {
            throw new InvalidArgumentException(self::MISSING_EVIDENCE);
        }

        $evidence = $this->amountEvidence($payment);
        $tender = $physical->tendered_amount;
        $change = $physical->change_amount;
        $validTender = $cash
            ? $tender !== null && $change !== null && ! BigDecimal::of($change)->isNegative()
                && BigDecimal::of($change)->isEqualTo($payment->change_amount ?? '-1')
                && BigDecimal::of($tender)->minus($change)->isEqualTo($evidence['received'])
            : $tender === null && $change === null && BigDecimal::of($payment->change_amount ?? '-1')->isZero();
        if (! $validTender) {
            throw new InvalidArgumentException(self::MISSING_EVIDENCE);
        }

        return $evidence;
    }

    /** @return ReceiptAmountEvidence */
    private function amountEvidence(SalesOrderPayment $receipt): array
    {
        $precision = $receipt->monetary_precision;
        if ($precision === null || $precision < MonetaryPrecisionService::MIN_PRECISION || $precision > MonetaryPrecisionService::MAX_PRECISION
            || $receipt->amount === null || $receipt->received_amount === null || $receipt->settlement_rounding === null || $receipt->excess_amount === null) {
            throw new InvalidArgumentException(self::MISSING_EVIDENCE);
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
