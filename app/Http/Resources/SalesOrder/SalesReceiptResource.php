<?php

declare(strict_types=1);

namespace App\Http\Resources\SalesOrder;

use App\Models\SalesReceipt;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin SalesReceipt */
final class SalesReceiptResource extends JsonResource
{
    private bool $posProof = false;

    public static function forPos(SalesReceipt $receipt): self
    {
        $resource = new self($receipt);
        $resource->posProof = true;

        return $resource;
    }

    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'user_id' => $this->user_id,
            'cash_register_shift_id' => $this->cash_register_shift_id,
            'receiving_store_id' => $this->receiving_store_id,
            'sales_order_payment_id' => $this->sales_order_payment_id,
            'payment_method' => $this->payment_method->value,
            'received_amount' => $this->received_amount,
            'applied_amount' => $this->whenLoaded('payment', fn () => $this->payment?->amount),
            'settlement_rounding' => $this->settlement_rounding,
            'excess_amount' => $this->excess_amount,
            'tendered_amount' => $this->tendered_amount,
            'change_amount' => $this->change_amount,
            'monetary_precision' => $this->monetary_precision,
            'effective_business_date' => $this->effective_business_date,
            'effective_at' => $this->effective_at?->toISOString(),
            'registered_at' => $this->registered_at->toISOString(),
            'confirmed_at' => $this->confirmed_at?->toISOString(),
            'reference' => $this->reference,
            'proof_url' => $this->proof() === null
                ? null
                : route($this->posProof ? 'pos.sales.receipts.proof' : 'sales-orders.receipts.proof', [$this->sales_order_id, $this->id]),
        ];
    }
}
