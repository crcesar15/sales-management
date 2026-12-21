<?php

declare(strict_types=1);

namespace App\Http\Resources\CashRegisterShift;

use App\Models\CashRegisterCorrection;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin CashRegisterCorrection */
final class CashRegisterCorrectionResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'movement_id' => $this->movement_id,
            'previous_id' => $this->previous_id,
            'action' => $this->action,
            'amount' => $this->amount,
            'type' => $this->type?->value,
            'reason' => $this->reason,
            'mode' => $this->mode,
            'actor' => $this->whenLoaded('actor', fn (User $actor) => ['id' => $actor->id, 'full_name' => $actor->full_name]),
            'created_at' => $this->created_at?->toISOString(),
            'original_precision' => $this->original_precision,
            'precision_evidence' => $this->precision_evidence,
        ];
    }
}
