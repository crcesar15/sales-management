<?php

declare(strict_types=1);

namespace App\Http\Resources\SalesOrderPayment;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin \App\Models\SalesOrderPayment */
final class SalesOrderPaymentResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'user_id' => $this->user_id,
            'cash_register_shift_id' => $this->cash_register_shift_id,
            'payment_method' => $this->payment_method->value,
            'amount' => (float) $this->amount,
            'tendered_amount' => $this->tendered_amount === null ? null : (float) $this->tendered_amount,
            'change_amount' => (float) $this->change_amount,
            'exact' => [
                'amount' => $this->amount,
                'tendered_amount' => $this->tendered_amount,
                'change_amount' => $this->change_amount,
                'received_amount' => $this->received_amount,
                'settlement_rounding' => $this->settlement_rounding,
                'excess_amount' => $this->excess_amount,
                'monetary_precision' => $this->monetary_precision,
            ],
            'reference' => $this->reference,
            'application_status' => $this->when($this->relationLoaded('reassignment'), fn (): string => $this->reassignment === null ? 'active' : 'annulled'),
            'created_at' => $this->created_at?->toISOString(),
            'effective_at' => $this->effective_at?->toISOString(),
            'effective_business_date' => $this->effective_business_date,
            'business_date_source' => $this->effective_business_date === null ? 'reference' : 'proven',
        ];
    }
}
