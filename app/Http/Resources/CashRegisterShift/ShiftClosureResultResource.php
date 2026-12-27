<?php

declare(strict_types=1);

namespace App\Http\Resources\CashRegisterShift;

use App\Models\CashRegisterShift;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin CashRegisterShift */
final class ShiftClosureResultResource extends JsonResource
{
    public function __construct(CashRegisterShift $shift, private readonly bool $canViewHistory)
    {
        parent::__construct($shift);
    }

    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'status' => $this->status->value,
            'user' => $this->whenLoaded('cashier', self::identity(...), null),
            'closed_by' => $this->whenLoaded('closer', self::identity(...), null),
            'closed_at' => $this->closed_at?->toISOString(),
            ...$this->openingBusinessContext(),
            'closure_timing' => $this->committedClosureTiming(),
            'exact' => [
                'closing_balance' => $this->closing_balance,
                'expected_closing' => $this->expected_closing,
                'difference' => $this->difference,
            ],
            'can_view_history' => $this->canViewHistory,
            ...$this->committedQrReview(),
        ];
    }

    /** @return array{id: int, full_name: string} */
    private static function identity(User $user): array
    {
        return ['id' => $user->id, 'full_name' => $user->full_name];
    }
}
