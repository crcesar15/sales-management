<?php

declare(strict_types=1);

namespace App\Services;

use App\Enums\PaymentMethod;
use App\Enums\SalesOrderOrigin;
use App\Models\CashRegisterShift;
use App\Models\SalesOrder;
use App\Models\SalesOrderPayment;
use App\Models\SalesPaymentReplacement;
use App\Models\SalesReceipt;
use App\Models\User;
use Brick\Math\BigDecimal;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

final class SalesPaymentReplacementService
{
    private const STALE = 'The payment or shift has changed. Review it before replacing the amount.';

    public function __construct(
        private readonly BusinessClock $clock,
        private readonly ReportingScopeService $scope,
        private readonly MonetaryPrecisionService $money,
        private readonly SalesPaymentAnnulmentService $receiptRules,
        private readonly ReceiptReassignmentService $positions,
    ) {}

    public function replace(User $actor, SalesOrder $sale, SalesOrderPayment $coordinates, int $expectedVersion, string $operation, string $mode, string $receivedAmount, string $reason, string $evidence): SalesPaymentReplacement
    {
        return DB::transaction(function () use ($actor, $sale, $coordinates, $expectedVersion, $operation, $mode, $receivedAmount, $reason, $evidence): SalesPaymentReplacement {
            // Share the clock lock with receipt writers, then serialize against close on the original receiving shift.
            $this->clock->lock();
            $shift = CashRegisterShift::query()->lockForUpdate()->find($coordinates->cash_register_shift_id);
            $sale = SalesOrder::query()->lockForUpdate()->findOrFail($sale->id);
            $root = $sale->payments()->lockForUpdate()->findOrFail($coordinates->id);
            $receipt = $root->collectionReceipt()->lockForUpdate()->first();

            $current = User::query()->find($actor->id);
            abort_unless($current !== null && $current->status === 'active'
                && $current->admin_password_generation === $actor->admin_password_generation, 401);
            $stores = $this->scope->storeIds($current);
            abort_unless($this->receiptRules->canCorrect($current) && $this->receiptRules->canSeeSale($current, $sale, $stores), 403);
            abort_if(($shift !== null && ! $this->receiptRules->canSeeShift($current, $shift, $stores))
                || ($root->receiving_store_id !== null && ! in_array($root->receiving_store_id, $stores, true))
                || ($receipt !== null && ! in_array($receipt->receiving_store_id, $stores, true)), 403);
            if ($shift === null || $root->cash_register_shift_id !== $shift->id || $receipt === null) {
                throw new InvalidArgumentException(self::STALE);
            }

            // A replay is checked against its own immutable result, not against today's version or shift mode.
            $received = BigDecimal::of($receivedAmount);
            $previous = SalesPaymentReplacement::query()->with('replacementPayment')->where('operation_id', $operation)->first();
            if ($previous !== null) {
                $priorAmount = $previous->replacementPayment?->received_amount;
                if ($previous->root_payment_id !== $root->id || $previous->sales_receipt_id !== $receipt->id
                    || $previous->cash_register_shift_id !== $shift->id || $previous->actor_id !== $current->id
                    || $previous->version !== $expectedVersion + 1 || $previous->mode !== $mode || $previous->reason !== $reason
                    || $previous->evidence !== $evidence || $priorAmount === null || ! $received->isEqualTo($priorAmount)) {
                    throw new InvalidArgumentException('This replacement operation was already used with different details.');
                }

                return $previous;
            }

            $latest = $root->latestAmountReplacement()->first();
            if ($this->receiptRules->mode($shift) !== $mode || ($latest->version ?? 0) !== $expectedVersion) {
                throw new InvalidArgumentException(self::STALE);
            }
            $active = $latest === null ? $root : $sale->payments()->lockForUpdate()->findOrFail($latest->replacement_payment_id);
            $this->assertEligible($sale, $root, $active, $shift, $receipt, $mode);

            $precision = $root->monetary_precision ?? throw new InvalidArgumentException(self::STALE);
            $oldAmount = BigDecimal::of($active->amount ?? throw new InvalidArgumentException(self::STALE));
            $applied = $sale->exactAppliedAmount();
            $total = BigDecimal::of($sale->total ?? throw new InvalidArgumentException(self::STALE));
            $otherPayments = $applied->minus($oldAmount);
            if (! $received->isPositive() || $received->strippedOfTrailingZeros()->getScale() > $precision
                || $received->isEqualTo($active->received_amount ?? '0') || $otherPayments->isNegative() || $applied->isGreaterThan($total)) {
                throw new InvalidArgumentException('The replacement amount cannot be applied using the original rules.');
            }
            $split = $this->money->splitCollection($total->minus($otherPayments), $received, $precision);
            if (! $split['excess']->isZero()) {
                throw new InvalidArgumentException('The replacement cannot create excess or a refund.');
            }
            $postReceivable = $this->hasReceivable($sale, $active, $oldAmount, lock: true);

            // This is an application version, not another physical receipt or evidence of a new tender.
            $replacement = $sale->payments()->create([
                'user_id' => $root->user_id,
                'cash_register_shift_id' => $shift->id,
                'receiving_store_id' => $root->receiving_store_id,
                'payment_method' => $root->payment_method,
                'effective_business_date' => $root->effective_business_date,
                'effective_at' => $root->effective_at,
                'reference' => $root->reference,
                'monetary_precision' => $precision,
                'amount' => $split['applied'],
                'received_amount' => $split['received'],
                'settlement_rounding' => $split['settlement_rounding'],
                'excess_amount' => $split['excess'],
                'change_amount' => BigDecimal::zero(),
            ]);
            $link = SalesPaymentReplacement::query()->create([
                'root_payment_id' => $root->id, 'predecessor_payment_id' => $active->id, 'replacement_payment_id' => $replacement->id,
                'sales_receipt_id' => $receipt->id, 'cash_register_shift_id' => $shift->id, 'actor_id' => $current->id,
                'operation_id' => $operation, 'version' => $expectedVersion + 1, 'mode' => $mode, 'reason' => $reason, 'evidence' => $evidence,
            ]);
            if ($postReceivable) {
                foreach (['charge' => [$active, $oldAmount], 'payment' => [$replacement, $split['applied']]] as $type => [$payment, $amount]) {
                    $sale->receivableEntries()->create([
                        'customer_id' => $sale->customer_id, 'user_id' => $current->id, 'type' => $type, 'amount' => $amount,
                        'sales_order_payment_id' => $payment->id, 'sales_payment_replacement_id' => $link->id,
                    ]);
                }
            }
            $this->positions->updateFinancialPosition($sale, $otherPayments->plus($split['applied']), preserveCommercialHistory: true);

            return $link;
        }, attempts: 3);
    }

    /** @return list<array{payment_id: int, active_payment_id: int, expected_version: int, mode: 'open'|'historical', monetary_precision: int}> */
    public function targets(User $actor, SalesOrder $sale): array
    {
        $stores = $this->scope->storeIds($actor);
        if (! $this->receiptRules->canCorrect($actor) || ! $this->receiptRules->canSeeSale($actor, $sale, $stores)) {
            return [];
        }
        $sale->loadMissing(['payments.cashRegisterShift.register', 'payments.collectionReceipt', 'payments.latestAmountReplacement',
            'payments.introducedByReplacement', 'payments.supersededByReplacement', 'payments.annulment', 'payments.reassignment']);
        $payments = $sale->payments->keyBy('id');
        $targets = [];
        foreach ($payments as $root) {
            $shift = $root->cashRegisterShift;
            $receipt = $root->collectionReceipt;
            if ($shift === null || $receipt === null || ! $this->visible($actor, $sale, $root, $shift, $stores)
                || ! in_array($receipt->receiving_store_id, $stores, true) || ($mode = $this->receiptRules->mode($shift)) === null) {
                continue;
            }
            $latest = $root->latestAmountReplacement;
            $active = $latest === null ? $root : $payments->get($latest->replacement_payment_id);
            if ($active === null) {
                continue;
            }
            try {
                $this->assertEligible($sale, $root, $active, $shift, $receipt, $mode);
                $this->hasReceivable($sale, $active, BigDecimal::of($active->amount ?? '0'), lock: false);
            } catch (InvalidArgumentException) {
                continue;
            }
            $targets[] = ['payment_id' => $root->id, 'active_payment_id' => $active->id, 'expected_version' => $latest->version ?? 0,
                'mode' => $mode, 'monetary_precision' => $root->monetary_precision ?? throw new InvalidArgumentException(self::STALE)];
        }

        return $targets;
    }

    /**
     * @param  list<array<string, mixed>>  $rows
     * @return list<array<string, mixed>>
     */
    public function markSupersededPayments(SalesOrder $sale, array $rows): array
    {
        $sale->loadMissing('payments.supersededByReplacement');
        $superseded = $sale->payments->whereNotNull('supersededByReplacement')->modelKeys();

        return array_map(static fn (array $row): array => in_array($row['id'], $superseded, true)
            ? array_replace($row, ['application_status' => 'annulled']) : $row, $rows);
    }

    /** @return list<array<string, mixed>> */
    public function forSale(User $actor, SalesOrder $sale): array
    {
        return $this->history($actor, SalesPaymentReplacement::query()->whereHas('rootPayment', fn ($payments) => $payments->where('sales_order_id', $sale->id)));
    }

    /** @return list<array<string, mixed>> */
    public function forShift(User $actor, CashRegisterShift $shift): array
    {
        return $this->history($actor, SalesPaymentReplacement::query()->where('cash_register_shift_id', $shift->id));
    }

    private function assertEligible(SalesOrder $sale, SalesOrderPayment $root, SalesOrderPayment $active, CashRegisterShift $shift, SalesReceipt $receipt, string $mode): void
    {
        $root->loadMissing(['annulment', 'reassignment', 'introducedByReplacement']);
        $active->loadMissing(['annulment', 'reassignment', 'supersededByReplacement']);
        // A1 is not a way to turn a fully settled POS sale into a credit sale. Other correction types are terminal for A1.
        if ($sale->origin === SalesOrderOrigin::POS || $sale->customer_id === null || $root->introducedByReplacement !== null
            || $root->annulment !== null || $root->reassignment !== null || $active->annulment !== null
            || $active->reassignment !== null || $active->supersededByReplacement !== null || $receipt->documentCorrections()->exists()) {
            throw new InvalidArgumentException('This payment cannot be replaced after an incompatible correction.');
        }
        $this->receiptRules->originalApplication($sale, $root, $shift, $receipt);
        if (! BigDecimal::of($root->excess_amount ?? '0')->isZero() || ! BigDecimal::of($root->change_amount ?? '0')->isZero()) {
            throw new InvalidArgumentException('This replacement does not support receipts with excess or recorded change.');
        }
        if ($mode === 'historical' && ($shift->closing_snapshot === null || ($root->payment_method === PaymentMethod::QR
            && ! collect($shift->closing_snapshot['confirmed_qr_receipts'] ?? [])->contains(
                fn (array $row): bool => $row['receipt_id'] === $receipt->id && $row['sales_order_payment_id'] === $root->id,
            )))) {
            throw new InvalidArgumentException('The original closing evidence is missing.');
        }
    }

    private function hasReceivable(SalesOrder $sale, SalesOrderPayment $active, BigDecimal $amount, bool $lock): bool
    {
        $covered = $this->receiptRules->requiresReceivableCharge($sale, $active, $amount, lock: $lock);
        if ($sale->fulfilled_at !== null && ! $covered) {
            throw new InvalidArgumentException('The original receivable entry does not match this payment.');
        }

        return $covered;
    }

    /** @param list<int> $stores */
    private function visible(User $actor, SalesOrder $sale, SalesOrderPayment $root, CashRegisterShift $shift, array $stores): bool
    {
        return $this->receiptRules->canSeeSale($actor, $sale, $stores)
            && $this->receiptRules->canSeeShift($actor, $shift, $stores)
            && in_array($root->receiving_store_id, $stores, true);
    }

    /**
     * @param  Builder<SalesPaymentReplacement>  $query
     * @return list<array<string, mixed>>
     */
    private function history(User $actor, Builder $query): array
    {
        $stores = $this->scope->storeIds($actor);
        $history = [];
        $links = $query->with(['rootPayment.salesOrder', 'rootPayment.cashRegisterShift.register', 'predecessorPayment',
            'replacementPayment', 'receipt', 'actor'])->orderBy('id')->get();
        foreach ($links as $link) {
            $root = $link->rootPayment;
            $sale = $root?->salesOrder;
            $shift = $root?->cashRegisterShift;
            $receipt = $link->receipt;
            if ($root === null || $sale === null || $shift === null || $shift->id !== $link->cash_register_shift_id
                || $receipt === null || $receipt->sales_order_payment_id !== $root->id || $receipt->cash_register_shift_id !== $shift->id
                || ! in_array($receipt->receiving_store_id, $stores, true) || ! $this->visible($actor, $sale, $root, $shift, $stores)) {
                continue;
            }
            $history[] = [
                'kind' => 'replacement', 'operation_id' => $link->operation_id, 'mode' => $link->mode, 'version' => $link->version,
                'receipt_id' => $link->sales_receipt_id, 'root_payment_id' => $root->id, 'payment_id' => $link->predecessor_payment_id,
                'replacement_payment_id' => $link->replacement_payment_id, 'sales_order_id' => $sale->id,
                'actor_id' => $link->actor_id, 'actor_name' => $link->actor?->full_name,
                'collector_id' => $root->user_id, 'receiving_store_id' => $root->receiving_store_id, 'receiving_shift_id' => $shift->id,
                'previous_received_amount' => $link->predecessorPayment?->received_amount,
                'received_amount' => $link->replacementPayment?->received_amount, 'reason' => $link->reason, 'evidence' => $link->evidence,
                'registered_at' => $link->created_at->toISOString(),
            ];
        }

        return $history;
    }
}
