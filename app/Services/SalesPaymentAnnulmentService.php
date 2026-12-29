<?php

declare(strict_types=1);

namespace App\Services;

use App\Enums\CashRegisterShiftStatus;
use App\Enums\PaymentMethod;
use App\Enums\PermissionsEnum;
use App\Enums\SalesOrderOrigin;
use App\Enums\SalesOrderStatus;
use App\Models\CashRegisterShift;
use App\Models\SalesOrder;
use App\Models\SalesOrderPayment;
use App\Models\SalesPaymentAnnulment;
use App\Models\SalesReceipt;
use App\Models\User;
use Brick\Math\BigDecimal;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use LogicException;

/** @phpstan-type AnnulmentHistory array{kind: 'annulment', payment_id: int, operation_id: string, reason: string, actor_id: int, registered_at: string} */
final class SalesPaymentAnnulmentService
{
    public function __construct(
        private readonly BusinessClock $clock,
        private readonly ReportingScopeService $scope,
        private readonly MonetaryPrecisionService $money,
        private readonly ReceiptReassignmentService $positions,
    ) {}

    public function annul(User $actor, SalesOrder $sale, int $paymentId, int $version, string $operation, string $mode, string $reason): void
    {
        // Discover only the lock coordinates here. The sale, payment and custody are rechecked under locks.
        $coordinates = $sale->payments()->findOrFail($paymentId);
        DB::transaction(function () use ($actor, $sale, $coordinates, $version, $operation, $mode, $reason): void {
            $this->clock->lock();
            $shift = $coordinates->cash_register_shift_id === null ? null
                : CashRegisterShift::query()->lockForUpdate()->find($coordinates->cash_register_shift_id);
            $sale = SalesOrder::query()->lockForUpdate()->findOrFail($sale->id);
            $payment = $sale->payments()->lockForUpdate()->findOrFail($coordinates->id);
            $receipt = $payment->collectionReceipt()->lockForUpdate()->first();

            $current = User::query()->find($actor->id);
            abort_unless($current !== null && $current->status === 'active'
                && $current->admin_password_generation === $actor->admin_password_generation, 401);
            $stores = $this->scope->storeIds($current);
            abort_unless($this->canCorrect($current) && $this->canSeeSale($current, $sale, $stores)
                && $this->has($current, PermissionsEnum::SHIFTS_VIEW), 403);
            abort_if(($shift !== null && ! $this->canSeeShift($current, $shift, $stores))
                || ($payment->receiving_store_id !== null && ! in_array($payment->receiving_store_id, $stores, true)), 403);
            if ($mode !== 'open' || $shift?->id !== $payment->cash_register_shift_id) {
                throw new InvalidArgumentException('The payment or shift has changed. Review it before annulling.');
            }

            $previous = SalesPaymentAnnulment::query()->where('operation_id', $operation)->first();
            if ($previous !== null) {
                if ($previous->sales_order_payment_id !== $payment->id || $previous->cash_register_shift_id !== $shift?->id
                    || $previous->actor_id !== $current->id || $previous->expected_version !== $version
                    || $previous->mode !== $mode || $previous->reason !== $reason) {
                    throw new InvalidArgumentException('This annulment operation was already used with different details.');
                }

                return;
            }
            if ($shift === null || $this->mode($shift) !== 'open'
                || $payment->annulment()->exists() || $payment->reassignment()->exists()
                || $payment->supersededByReplacement()->exists() || $payment->introducedByReplacement()->exists()
                || (int) $receipt?->documentCorrections()->max('version') !== $version) {
                throw new InvalidArgumentException('The payment or shift has changed. Review it before annulling.');
            }
            $amount = $this->annullableApplication($sale, $payment, $shift, $receipt);
            $applied = $sale->exactAppliedAmount();
            if ($sale->total === null || $applied->isGreaterThan($sale->total) || $applied->isLessThan($amount)) {
                throw new InvalidArgumentException('The recorded sale balance cannot support this annulment.');
            }
            $reverse = $this->requiresReceivableCharge($sale, $payment, $amount);
            $annulment = $payment->annulment()->create([
                'cash_register_shift_id' => $shift->id, 'actor_id' => $current->id,
                'operation_id' => $operation, 'mode' => $mode, 'expected_version' => $version, 'reason' => $reason,
            ]);
            if ($reverse) {
                $sale->receivableEntries()->create([
                    'customer_id' => $sale->customer_id, 'user_id' => $current->id, 'type' => 'charge', 'amount' => $amount,
                    'sales_order_payment_id' => $payment->id, 'sales_payment_annulment_id' => $annulment->id,
                ]);
            }
            // Strictly below the original total: the shared financial updater only changes payment_status.
            $this->positions->updateFinancialPosition($sale, $applied->minus($amount));
        }, attempts: 3);
    }

    /** @return array<int, array{can_annul: bool, mode: 'open'|'historical', version: int, annulment: AnnulmentHistory|null}> */
    public function forSale(User $actor, SalesOrder $sale): array
    {
        $stores = $this->scope->storeIds($actor);
        if (! $this->canSeeSale($actor, $sale, $stores) || ! $this->has($actor, PermissionsEnum::SHIFTS_VIEW)) {
            return [];
        }
        $sale->loadMissing(['payments.cashRegisterShift.register', 'payments.annulment', 'payments.reassignment',
            'payments.supersededByReplacement', 'payments.introducedByReplacement',
            'payments.collectionReceipt' => fn ($receipts) => $receipts->withMax('documentCorrections', 'version')]);
        $detail = [];
        foreach ($sale->payments as $payment) {
            $shift = $payment->cashRegisterShift;
            if ($shift === null || ! $this->canSeeShift($actor, $shift, $stores)
                || ! in_array($payment->receiving_store_id, $stores, true) || ($mode = $this->mode($shift)) === null) {
                continue;
            }
            $annulment = $payment->annulment;
            $receipt = $payment->collectionReceipt;
            $eligible = false;
            if ($mode === 'open' && $annulment === null && $payment->reassignment === null && $payment->supersededByReplacement === null
                && $payment->introducedByReplacement === null && $this->canCorrect($actor)) {
                try {
                    $this->annullableApplication($sale, $payment, $shift, $receipt);
                    $eligible = true;
                } catch (InvalidArgumentException) {
                    // Do not offer annulment for ineligible applications.
                }
            }
            if ($eligible || $annulment?->cash_register_shift_id === $shift->id) {
                $detail[$payment->id] = [
                    'can_annul' => $eligible, 'mode' => $mode,
                    'version' => (int) $receipt?->getAttribute('document_corrections_max_version'),
                    'annulment' => $annulment === null ? null : $this->history($annulment),
                ];
            }
        }

        return $detail;
    }

    /** @return list<AnnulmentHistory> */
    public function forShift(User $actor, CashRegisterShift $shift): array
    {
        $stores = $this->scope->storeIds($actor);
        if (! $this->has($actor, PermissionsEnum::SALES_VIEW) || ! $this->canSeeShift($actor, $shift, $stores)) {
            return [];
        }
        $history = [];
        $annulments = SalesPaymentAnnulment::query()->where('cash_register_shift_id', $shift->id)
            ->with('payment.salesOrder')->orderBy('id')->get();
        foreach ($annulments as $annulment) {
            $payment = $annulment->payment;
            $sale = $payment?->salesOrder;
            if ($sale !== null && $payment->cash_register_shift_id === $shift->id
                && in_array($payment->receiving_store_id, $stores, true) && $this->canSeeSale($actor, $sale, $stores)) {
                $history[] = $this->history($annulment);
            }
        }

        return $history;
    }

    /** @return 'open'|'historical'|null */
    public function mode(CashRegisterShift $shift): ?string
    {
        return match ($shift->status) {
            CashRegisterShiftStatus::OPEN => $shift->closed_at === null ? 'open' : null,
            CashRegisterShiftStatus::CLOSED, CashRegisterShiftStatus::FORCED_CLOSE => $shift->closed_at === null ? null : 'historical',
        };
    }

    /** @param list<int> $stores */
    public function canSeeSale(User $actor, SalesOrder $sale, array $stores): bool
    {
        return $actor->status === 'active' && $this->has($actor, PermissionsEnum::SALES_VIEW)
            && in_array($sale->store_id, $stores, true)
            && ($sale->user_id === $actor->id || $this->has($actor, PermissionsEnum::SALES_VIEW_ALL));
    }

    /** @param list<int> $stores */
    public function canSeeShift(User $actor, CashRegisterShift $shift, array $stores): bool
    {
        return $this->has($actor, PermissionsEnum::SHIFTS_VIEW) && in_array($shift->register?->store_id, $stores, true)
            && ($shift->user_id === $actor->id || $this->has($actor, PermissionsEnum::SHIFTS_VIEW_ALL));
    }

    public function canCorrect(User $actor): bool
    {
        return $this->has($actor, PermissionsEnum::SALES_MANAGE) && $this->has($actor, PermissionsEnum::SALES_CORRECT_RECEIPT);
    }

    public function originalApplication(SalesOrder $sale, SalesOrderPayment $payment, CashRegisterShift $shift, ?SalesReceipt $receipt): BigDecimal
    {
        $missing = 'The payment lacks the original amount or custody evidence required for annulment.';
        $precision = $payment->monetary_precision;
        $cash = $payment->payment_method === PaymentMethod::CASH;
        if (! in_array($sale->status, [SalesOrderStatus::VALIDATED, SalesOrderStatus::FULFILLED, SalesOrderStatus::COMPLETED], true)
            || (! $cash && $payment->payment_method !== PaymentMethod::QR) || $shift->opened_at === null
            || $payment->user_id !== $shift->user_id || $payment->receiving_store_id === null
            || $payment->receiving_store_id !== $shift->register?->store_id || $payment->effective_business_date === null
            || $precision === null || $precision < MonetaryPrecisionService::MIN_PRECISION || $precision > MonetaryPrecisionService::MAX_PRECISION
            || $payment->amount === null || $payment->received_amount === null || $payment->settlement_rounding === null || $payment->excess_amount === null) {
            throw new InvalidArgumentException($missing);
        }
        $effective = $payment->effective_at;
        if ($receipt !== null && ($receipt->sales_order_id !== $sale->id || $receipt->user_id !== $payment->user_id
            || $receipt->cash_register_shift_id !== $shift->id || $receipt->receiving_store_id !== $payment->receiving_store_id
            || $receipt->payment_method !== $payment->payment_method || $receipt->effective_business_date !== $payment->effective_business_date
            || $receipt->effective_at?->toISOString() !== $effective?->toISOString() || $receipt->monetary_precision !== $precision
            || $receipt->received_amount !== $payment->received_amount || $receipt->settlement_rounding !== $payment->settlement_rounding
            || $receipt->excess_amount !== $payment->excess_amount
            || ($cash ? $receipt->confirmed_at !== null : $receipt->confirmed_at?->eq($receipt->registered_at) !== true))) {
            throw new InvalidArgumentException($missing);
        }
        $registered = $receipt->registered_at ?? ($cash ? $effective : null);
        if ($registered === null || $registered->lt($shift->opened_at)
            // The shift lock orders receipt registration and closing; closed_at stores whole seconds.
            || ($shift->closed_at === null ? $registered->isFuture() : $registered->startOfSecond()->gt($shift->closed_at))
            || $effective?->gt($registered) === true || ($cash && $effective?->lt($shift->opened_at) === true)) {
            throw new InvalidArgumentException($missing);
        }
        if ($cash) {
            // Use the receiving shift's recorded zone, never today's business settings.
            $zone = $shift->business_timezone;
            $date = $payment->effective_business_date;
            if ($zone === null || $date < ($shift->business_date ?? $shift->opened_at->toImmutable()->setTimezone($zone)->toDateString())
                || $date > $registered->setTimezone($zone)->toDateString()
                || ($effective !== null && $date !== $effective->setTimezone($zone)->toDateString())) {
                throw new InvalidArgumentException($missing);
            }
        }
        $amount = BigDecimal::of($payment->amount);
        $received = BigDecimal::of($payment->received_amount);
        if (! $amount->isPositive() || ! $received->isPositive() || $received->strippedOfTrailingZeros()->getScale() > $precision) {
            throw new InvalidArgumentException($missing);
        }
        $split = $this->money->splitCollection($amount, $received, $precision);
        if (! $split['applied']->isEqualTo($amount) || ! $split['settlement_rounding']->isEqualTo($payment->settlement_rounding)
            || ! $split['excess']->isEqualTo($payment->excess_amount) || ($cash && ! $split['excess']->isZero())) {
            throw new InvalidArgumentException($missing);
        }

        return $amount;
    }

    public function requiresReceivableCharge(SalesOrder $sale, SalesOrderPayment $payment, BigDecimal $amount, bool $lock = true): bool
    {
        $entries = $sale->receivableEntries()->where('sales_order_payment_id', $payment->id)
            ->when($lock, fn ($query) => $query->lockForUpdate())->get();
        if ($entries->isNotEmpty()) {
            $source = $entries->first();
            if ($entries->count() !== 1 || $source->customer_id !== $sale->customer_id
                || $source->type !== 'payment' || $source->amount === null || ! $amount->isEqualTo($source->amount)) {
                throw new InvalidArgumentException('The original receivable entry does not match this payment.');
            }

            return true;
        }

        // A pre-delivery advance reduced the initial charge instead of posting a separate payment entry.
        // Never originate a new customer receivable for an anonymous or POS sale.
        if ($sale->origin !== SalesOrderOrigin::ADMINISTRATION || $sale->customer_id === null || $sale->fulfilled_at === null) {
            return false;
        }
        if ($payment->created_at?->lte($sale->fulfilled_at) !== true) {
            throw new InvalidArgumentException('The original receivable entry does not match this payment.');
        }

        return true;
    }

    private function annullableApplication(SalesOrder $sale, SalesOrderPayment $payment, CashRegisterShift $shift, ?SalesReceipt $receipt): BigDecimal
    {
        $amount = $this->originalApplication($sale, $payment, $shift, $receipt);
        // Original validation matches the stored excess to the exact split and verifies QR confirmation.
        $excess = $payment->excess_amount;
        if ($payment->payment_method === PaymentMethod::QR && $excess !== null && BigDecimal::of($excess)->isPositive()) {
            throw new InvalidArgumentException('A confirmed QR payment with excess cannot be annulled.');
        }

        return $amount;
    }

    /** @return AnnulmentHistory */
    private function history(SalesPaymentAnnulment $annulment): array
    {
        return [
            'kind' => 'annulment', 'payment_id' => $annulment->sales_order_payment_id, 'operation_id' => $annulment->operation_id,
            'reason' => $annulment->reason, 'actor_id' => $annulment->actor_id, 'registered_at' => $annulment->created_at->toISOString() ?? throw new LogicException('An annulment requires a registration timestamp.'),
        ];
    }

    private function has(User $actor, PermissionsEnum $grant): bool
    {
        // At commit this actor is freshly read; do not rely on a cached role map.
        return $actor->getAllPermissions()->where('guard_name', 'web')->contains('name', $grant->value);
    }
}
