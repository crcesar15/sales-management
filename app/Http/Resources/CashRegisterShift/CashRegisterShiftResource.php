<?php

declare(strict_types=1);

namespace App\Http\Resources\CashRegisterShift;

use App\Enums\CashRegisterShiftStatus;
use App\Http\Resources\CashRegister\CashRegisterResource;
use App\Http\Resources\CashRegisterMovement\CashRegisterMovementResource;
use App\Models\CashRegisterMovement;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin \App\Models\CashRegisterShift */
final class CashRegisterShiftResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $open = $this->status === CashRegisterShiftStatus::OPEN;
        $expectedClosing = $open ? null : $this->expected_closing;
        $showBusinessContext = $request->routeIs('shifts.show', 'api.v1.pos.session', 'api.v1.pos.session.shift.*');

        return [
            'id' => $this->id ?? null,
            'cash_register_id' => $this->cash_register_id ?? null,
            'user_id' => $this->user_id ?? null,
            'status' => $this->status ?? null,
            'opening_balance' => $this->opening_balance ?? null,
            'opening_precision' => $this->when($request->routeIs('shifts.show'), fn () => $this->opening_precision),
            'closing_balance' => $this->closing_balance ?? null,
            'expected_closing' => $expectedClosing,
            'difference' => $this->difference ?? null,
            'exact' => [
                'opening_balance' => $this->opening_balance,
                'closing_balance' => $this->closing_balance,
                'expected_closing' => $expectedClosing,
                'difference' => $this->difference,
            ],
            'opened_at' => ! empty($this->opened_at) ? $this->opened_at->toISOString() : null,
            'closed_at' => ! empty($this->closed_at) ? $this->closed_at->toISOString() : null,
            ...($showBusinessContext ? $this->openingBusinessContext() : []),
            'closure_timing' => $this->when($showBusinessContext && ! $open, fn () => $this->committedClosureTiming()),
            'opening_notes' => $this->opening_notes ?? null,
            'closing_notes' => $this->closing_notes ?? null,
            'discrepancy_reason' => $this->discrepancy_reason ?? null,
            'cash_register' => $this->whenLoaded('register', fn ($register) => (new CashRegisterResource($register))->resolve()),
            'user' => $this->whenLoaded('cashier', self::identity(...)),
            'closed_by' => $this->whenLoaded('closer', self::identity(...)),
            'movements' => $this->whenLoaded('movements', fn () => $this->movements->map(function (CashRegisterMovement $movement) use ($request): array {
                $data = (new CashRegisterMovementResource($movement->withoutRelations()))->resolve($request);
                if ($movement->relationLoaded('user')) {
                    $data['user'] = $movement->user !== null ? self::identity($movement->user) : null;
                }

                return $data;
            })->all(), []),
            'created_at' => ! empty($this->created_at) ? $this->created_at->toISOString() : null,
            'updated_at' => ! empty($this->updated_at) ? $this->updated_at->toISOString() : null,
        ];
    }

    /** @return array{id: int, full_name: string} */
    private static function identity(User $user): array
    {
        return ['id' => $user->id, 'full_name' => $user->full_name];
    }
}
