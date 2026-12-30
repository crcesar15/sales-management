<?php

declare(strict_types=1);

namespace App\Http\Resources\SalesOrder;

use App\Http\Resources\CashRegisterShift\CashRegisterShiftResource;
use App\Http\Resources\SalesOrderItem\SalesOrderItemResource;
use App\Http\Resources\SalesOrderPayment\SalesOrderPaymentResource;
use App\Http\Resources\Store\StoreResource;
use App\Http\Resources\User\UserResource;
use App\Models\CashRegisterShift;
use App\Models\SalesOrder;
use App\Models\SalesOrderCancellationReturn;
use App\Models\SalesOrderPayment;
use App\Models\SalesReceipt;
use App\Models\User;
use App\Services\ShiftAccessService;
use Brick\Math\RoundingMode;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin \App\Models\SalesOrder */
final class SalesOrderResource extends JsonResource
{
    private bool $posProof = false;

    public static function forPos(SalesOrder $order): self
    {
        $resource = new self($order);
        $resource->posProof = true;

        return $resource;
    }

    /**
     * Transform the resource into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $showPayments = $this->relationLoaded('payments');
        $appliedAmount = $this->exactAppliedAmount();
        $outstandingBalance = $this->exactOutstandingBalance($appliedAmount);

        return [
            'id' => $this->id,
            'status' => $this->status->value,
            'payment_status' => $this->payment_status->value,
            'discount_type' => $this->discount_type->value,
            'discount_value' => (float) $this->discount_value,
            'sub_total' => (float) $this->sub_total,
            'discount' => (float) $this->discount,
            'tax_amount' => (float) $this->tax_amount,
            'total' => (float) $this->total,
            'outstanding_balance' => $outstandingBalance->toScale(2, RoundingMode::HalfUp)->toFloat(),
            'exact' => [
                'discount_value' => $this->discount_value,
                'sub_total' => $this->sub_total,
                'discount' => $this->discount,
                'tax_amount' => $this->tax_amount,
                'total' => $this->total,
                'outstanding_balance' => $outstandingBalance->toString(),
                'applied_amount' => $appliedAmount->toString(),
                'monetary_precision' => $this->monetary_precision,
                'tax_rate_snapshot' => $this->tax_rate_snapshot,
            ],
            'items_count' => $this->relationLoaded('items') ? $this->items->count() : $this->items()->count(),
            'token' => $this->token,
            'notes' => $this->notes,
            'validated_at' => $this->validated_at?->toISOString(),
            'fulfilled_at' => $this->fulfilled_at?->toISOString(),
            'completed_at' => $this->completed_at?->toISOString(),
            'paid_at' => $this->paid_at?->toISOString(),
            'cancelled_at' => $this->cancelled_at?->toISOString(),
            'cancelled_by' => $this->whenLoaded('canceller', fn (User $user): array => ['id' => $user->id, 'full_name' => $user->full_name]),
            'cancellation_cashier_status' => $this->when($this->relationLoaded('canceller'), fn () => $this->cancellation_cashier_status),
            'cancellation_reason' => $this->cancellation_reason,
            'cancellation_return' => $this->whenLoaded('cancellationReturn', fn (SalesOrderCancellationReturn $return): array => [
                'cash_amount' => $return->cash_amount,
                'qr_amount' => $return->qr_amount,
                'cash_register_shift_id' => $return->cash_register_shift_id,
                'user_id' => $return->user_id,
                'reason' => $return->reason,
                'recorded_at' => $return->recorded_at->toISOString(),
            ]),
            'customer_id' => $this->customer_id,
            'user_id' => $this->user_id,
            'store_id' => $this->store_id,
            'cash_register_shift_id' => $this->cash_register_shift_id,
            'fulfilled_by' => $this->fulfilled_by,
            'customer' => $this->whenLoaded('customer', fn () => [
                'id' => $this->customer?->id,
                'display_name' => $this->customer ? mb_trim($this->customer->first_name . ' ' . $this->customer->last_name) ?: $this->customer->tax_id_name : null,
                'email' => $this->customer?->email,
                'first_name' => $this->customer?->first_name,
                'last_name' => $this->customer?->last_name,
                'phone' => $this->customer?->phone,
                'tax_id' => $this->customer?->tax_id,
                'tax_id_name' => $this->customer?->tax_id_name,
            ]),
            'user' => $this->whenLoaded('user', fn (User $user): array => $user->trashed()
                ? ['id' => $user->id, 'full_name' => $user->full_name]
                : (new UserResource($user))->resolve()),
            'store' => $this->whenLoaded('store', fn () => (new StoreResource($this->store))->resolve()),
            'cash_register_shift' => $this->whenLoaded('cashRegisterShift', function (CashRegisterShift $shift) use ($request): ?array {
                $actor = $request->user();

                return $actor instanceof User && app(ShiftAccessService::class)->canViewShift($actor, $shift)
                    ? (new CashRegisterShiftResource($shift))->resolve($request)
                    : null;
            }),
            'fulfiller' => $this->whenLoaded('fulfiller', fn (User $user): array => ['id' => $user->id, 'full_name' => $user->full_name]),
            'items' => $this->relationLoaded('items')
                ? SalesOrderItemResource::collection($this->items)->resolve()
                : [],
            'payments' => $showPayments
                ? $this->payments->map(fn (SalesOrderPayment $payment): array => [
                    ...(new SalesOrderPaymentResource($payment))->resolve($request),
                    'receiving_store_id' => $payment->receiving_store_id,
                    ...($payment->relationLoaded('user') ? ['user_name' => $payment->user?->full_name] : []),
                    ...($payment->relationLoaded('receivingStore') ? ['receiving_store_name' => $payment->receivingStore?->name] : []),
                ])->values()->all()
                : [],
            'receipts' => $this->whenLoaded('receipts', fn () => $this->posProof
                ? $this->receipts->map(fn (SalesReceipt $receipt): array => SalesReceiptResource::forPos($receipt)->resolve($request))->values()->all()
                : SalesReceiptResource::collection($this->receipts)->resolve($request)),
            'created_at' => $this->created_at?->toISOString(),
            'updated_at' => $this->updated_at?->toISOString(),
        ];
    }
}
