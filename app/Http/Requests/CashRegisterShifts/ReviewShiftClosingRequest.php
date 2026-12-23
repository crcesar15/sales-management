<?php

declare(strict_types=1);

namespace App\Http\Requests\CashRegisterShifts;

use App\Models\CashRegisterShift;
use App\Services\ShiftAccessService;
use Illuminate\Foundation\Http\FormRequest;

final class ReviewShiftClosingRequest extends FormRequest
{
    public function authorize(ShiftAccessService $shiftAccess): bool
    {
        $actor = $this->user();
        $shift = $this->route('shift');

        return $actor !== null && $shift instanceof CashRegisterShift
            && $shiftAccess->canClose($actor, $shift, exceptional: $this->boolean('exceptional'));
    }

    /** @return array<string, list<string>> */
    public function rules(): array
    {
        return [
            'closing_balance' => ['bail', 'required', 'string', 'regex:/\A(?:[0-9]+(?:\.[0-9]+)?|\.[0-9]+)\z/'],
            'exceptional' => ['required', 'boolean:strict'],
        ];
    }
}
