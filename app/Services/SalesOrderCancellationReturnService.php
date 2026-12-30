<?php

declare(strict_types=1);

namespace App\Services;

use App\Enums\PaymentMethod;
use App\Enums\SalesOrderOrigin;
use App\Enums\SalesOrderPaymentStatus;
use App\Enums\SalesOrderStatus;
use App\Models\CashRegisterShift;
use App\Models\SalesOrder;
use App\Models\SalesOrderCancellationReturn;
use App\Models\SalesOrderPayment;
use App\Models\SalesReceipt;
use App\Models\User;
use Brick\Math\BigDecimal;
use Illuminate\Support\Str;
use InvalidArgumentException;

/** @phpstan-type ReturnInput array{operation_id: string, cash_amount: numeric-string, qr_amount: numeric-string, confirmed: true, cash_register_shift_id?: int|numeric-string|null} */
final class SalesOrderCancellationReturnService
{
    public function __construct(
        private readonly SaleAccessService $access,
        private readonly MonetaryPrecisionService $money,
    ) {}

    /** @return array{amount: string, shift: array{id: int, register: string}|null}|null */
    public function pageContext(SalesOrder $order, User $actor): ?array
    {
        if (! $this->access->canManage($actor, $order) || ($amount = $this->actualAdvance($order)) === null) {
            return null;
        }

        $shift = $this->access->ownReceivingShift($actor);
        $register = $shift?->register;

        return [
            'amount' => $amount->toString(),
            'shift' => $shift !== null && $register !== null && $this->access->canReturnCashInShift($actor, $order, $shift)
                ? ['id' => $shift->id, 'register' => $register->name]
                : null,
        ];
    }

    /** @param ReturnInput $input */
    public function lockPinnedShift(array $input, User $actor): ?CashRegisterShift
    {
        $id = $input['cash_register_shift_id'] ?? null;

        return $id !== null && BigDecimal::of($input['cash_amount'])->isPositive()
            ? CashRegisterShift::query()->where('user_id', $actor->id)->lockForUpdate()->find($id)
            : null;
    }

    /**
     * Runs under the order lock, and the pinned shift lock when cash was requested.
     *
     * @param  ReturnInput  $input
     * @return bool Whether to apply the cancellation (a matching replay needs no writes).
     */
    public function record(SalesOrder $order, User $actor, string $reason, array $input, ?CashRegisterShift $shift): bool
    {
        $operation = Str::lower($input['operation_id']);
        $cash = BigDecimal::of($input['cash_amount']);
        $qr = BigDecimal::of($input['qr_amount']);
        $shiftId = isset($input['cash_register_shift_id']) ? (int) $input['cash_register_shift_id'] : null;
        $original = SalesOrderCancellationReturn::query()->where('operation_id', $operation)->first();
        if ($original !== null) {
            $recordedCash = $original->cash_amount;
            $recordedQr = $original->qr_amount;
            if ($original->sales_order_id !== $order->id || $original->user_id !== $actor->id
                || $original->store_id !== $order->store_id || $original->cash_register_shift_id !== $shiftId
                || $order->status !== SalesOrderStatus::CANCELLED || $original->reason !== $reason
                || $recordedCash === null || $recordedQr === null
                || ! $cash->isEqualTo($recordedCash) || ! $qr->isEqualTo($recordedQr)) {
                throw new InvalidArgumentException(__('This operation does not match the recorded return.'));
            }

            return false;
        }

        $amount = $this->actualAdvance($order);
        if ($amount === null) {
            throw new InvalidArgumentException(__('This sale has no eligible advance with verifiable receipts.'));
        }
        if (! $cash->plus($qr)->isEqualTo($amount)) {
            throw new InvalidArgumentException(__('The returned cash and QR must equal the full amount received.'));
        }
        if ($shift !== null) {
            $shift->setRelation('register', $shift->register()->lockForUpdate()->first());
        }
        $validShift = $cash->isPositive()
            ? $this->access->canReturnCashInShift($actor, $order, $shift)
            : $shiftId === null;
        if (! $validShift) {
            throw new InvalidArgumentException(__('Cash returns require your selected open shift at the sale store. QR-only returns must not select a shift.'));
        }

        $order->cancellationReturn()->create([
            'operation_id' => $operation,
            'user_id' => $actor->id,
            'store_id' => $order->store_id,
            'cash_register_shift_id' => $shiftId,
            'cash_amount' => $cash,
            'qr_amount' => $qr,
            'reason' => $reason,
            'recorded_at' => now(),
        ]);

        return true;
    }

    public function actualAdvance(SalesOrder $order): ?BigDecimal
    {
        if ($order->origin !== SalesOrderOrigin::ADMINISTRATION || $order->status !== SalesOrderStatus::VALIDATED
            || $order->total === null || $order->validated_at === null || $order->fulfilled_at !== null || $order->fulfilled_by !== null
            || $order->completed_at !== null || $order->cancelled_at !== null || $order->cash_register_shift_id !== null
            || ! in_array($order->payment_status, [SalesOrderPaymentStatus::PARTIALLY_PAID, SalesOrderPaymentStatus::PAID], true)
            || $order->items()->whereHas('stockAllocations')->exists() || $order->receivableEntries()->exists()
            || $order->incomingReceiptReassignments()->exists() || $order->outgoingReceiptReassignments()->exists()) {
            return null;
        }

        $payments = $order->payments()
            ->with(['cashRegisterShift', 'reassignment', 'annulment', 'supersededByReplacement', 'introducedByReplacement'])
            ->get()->keyBy('id');
        $receipts = $order->receipts()->orderBy('id')->get();
        if ($receipts->isEmpty() || $receipts->count() !== $payments->count()) {
            return null;
        }

        $balance = BigDecimal::of($order->total);
        $receivedTotal = BigDecimal::of('0.00');
        foreach ($receipts as $receipt) {
            $payment = $payments->get($receipt->sales_order_payment_id);
            $appliedAmount = $payment?->amount;
            $receivedAmount = $receipt->received_amount;
            $settlementRounding = $receipt->settlement_rounding;
            if ($payment === null || $appliedAmount === null || $receivedAmount === null || $settlementRounding === null
                || ! $this->matchesOriginalPayment($receipt, $payment) || ! $balance->isPositive()) {
                return null;
            }

            $received = BigDecimal::of($receivedAmount);
            if (! $received->isPositive() || $received->strippedOfTrailingZeros()->getScale() > $receipt->monetary_precision) {
                return null;
            }

            $split = $this->money->splitCollection($balance, $received, $receipt->monetary_precision);
            if (! $split['excess']->isZero() || ! $split['applied']->isEqualTo($appliedAmount)
                || ! $split['settlement_rounding']->isEqualTo($settlementRounding)) {
                return null;
            }
            $balance = $split['balance'];
            $receivedTotal = $receivedTotal->plus($received);
        }

        $paid = $order->payment_status === SalesOrderPaymentStatus::PAID;

        return $paid === $balance->isZero() && $paid === ($order->paid_at !== null) ? $receivedTotal : null;
    }

    private function matchesOriginalPayment(SalesReceipt $receipt, SalesOrderPayment $payment): bool
    {
        // The receipt records retained funds; tender/change are not another source of collected cash.
        return $payment->reassignment === null && $payment->annulment === null
            && $payment->supersededByReplacement === null && $payment->introducedByReplacement === null
            && $payment->cashRegisterShift?->opened_at !== null
            && $receipt->registered_at->gte($payment->cashRegisterShift->opened_at)
            && $receipt->cash_register_shift_id === $payment->cash_register_shift_id
            && $receipt->receiving_store_id === $payment->receiving_store_id
            && $receipt->user_id === $payment->user_id && $receipt->user_id === $payment->cashRegisterShift->user_id
            && $receipt->payment_method === $payment->payment_method
            && in_array($receipt->payment_method->value, SalesOrderPayment::COLLECTION_METHODS, true)
            && ($receipt->payment_method !== PaymentMethod::QR || $receipt->confirmed_at !== null)
            && $receipt->effective_business_date === $payment->effective_business_date
            && $receipt->effective_at?->toISOString() === $payment->effective_at?->toISOString()
            && $receipt->reference === $payment->reference
            && $receipt->tendered_amount === $payment->tendered_amount
            && ($receipt->change_amount ?? '0.00') === $payment->change_amount
            && $receipt->monetary_precision >= MonetaryPrecisionService::MIN_PRECISION
            && $receipt->monetary_precision <= MonetaryPrecisionService::MAX_PRECISION
            && $receipt->monetary_precision === $payment->monetary_precision
            && $receipt->received_amount === $payment->received_amount
            && $receipt->settlement_rounding === $payment->settlement_rounding
            && $receipt->excess_amount !== null && BigDecimal::of($receipt->excess_amount)->isZero()
            && $receipt->excess_amount === $payment->excess_amount;
    }
}
