<?php

declare(strict_types=1);

namespace App\Http\Requests\Api\Pos;

use App\Enums\PermissionsEnum;
use App\Http\Requests\CashRegisterShifts\ValidatesQrClosureReview;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

final class ClosePosShiftRequest extends FormRequest
{
    use ValidatesQrClosureReview;

    public function authorize(): bool
    {
        $permission = $this->boolean('exceptional') ? PermissionsEnum::SHIFTS_MANAGE : PermissionsEnum::SHIFTS_CLOSE;

        return $this->user()?->can([PermissionsEnum::POS_ACCESS->value, $permission->value]) ?? false;
    }

    /** @return array<string, ValidationRule|array<mixed>|string> */
    public function rules(): array
    {
        return [
            'exceptional' => ['sometimes', 'boolean:strict'],
            'closing_balance' => ['required', 'numeric', 'min:0'],
            'closing_notes' => ['nullable', 'string'],
            'discrepancy_reason' => ['nullable', 'string', 'max:1000'],
            'review_token' => ['nullable', 'string', 'max:64'],
            ...$this->qrClosureReviewRules(),
        ];
    }
}
