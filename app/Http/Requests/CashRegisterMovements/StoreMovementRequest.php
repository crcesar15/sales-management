<?php

declare(strict_types=1);

namespace App\Http\Requests\CashRegisterMovements;

use App\Models\CashRegisterShift;
use App\Services\ShiftAccessService;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

final class StoreMovementRequest extends FormRequest
{
    public function authorize(ShiftAccessService $shiftAccess): bool
    {
        $actor = $this->user();
        $shift = $this->route('shift');

        return $actor !== null && $shift instanceof CashRegisterShift && $shiftAccess->canMove($actor, $shift);
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'type' => ['required', 'string', 'in:cash_in,cash_out'],
            'amount' => ['required', 'numeric', 'min:0.01'],
            'reason' => ['required', 'string', 'max:255'],
        ];
    }
}
