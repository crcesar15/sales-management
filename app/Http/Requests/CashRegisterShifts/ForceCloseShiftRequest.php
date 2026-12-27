<?php

declare(strict_types=1);

namespace App\Http\Requests\CashRegisterShifts;

use App\Models\CashRegisterShift;
use App\Services\ShiftAccessService;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

final class ForceCloseShiftRequest extends FormRequest
{
    use ValidatesQrClosureReview;

    public function authorize(ShiftAccessService $shiftAccess): bool
    {
        $actor = $this->user();
        $shift = $this->route('shift');

        return $actor !== null && $shift instanceof CashRegisterShift && $shiftAccess->canClose($actor, $shift, exceptional: true);
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'closing_balance' => ['required', 'numeric', 'min:0'],
            'closing_notes' => ['nullable', 'string'],
            'discrepancy_reason' => ['nullable', 'string', 'max:1000'],
            'review_token' => ['nullable', 'string', 'max:64'],
            ...$this->qrClosureReviewRules(),
        ];
    }
}
