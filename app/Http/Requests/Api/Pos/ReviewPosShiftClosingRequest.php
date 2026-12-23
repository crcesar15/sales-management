<?php

declare(strict_types=1);

namespace App\Http\Requests\Api\Pos;

use App\Enums\PermissionsEnum;
use Illuminate\Foundation\Http\FormRequest;

final class ReviewPosShiftClosingRequest extends FormRequest
{
    public function authorize(): bool
    {
        $permission = $this->boolean('exceptional') ? PermissionsEnum::SHIFTS_MANAGE : PermissionsEnum::SHIFTS_CLOSE;

        return $this->user()?->can([PermissionsEnum::POS_ACCESS->value, $permission->value]) ?? false;
    }

    /** @return array<string, list<string>> */
    public function rules(): array
    {
        return [
            'closing_balance' => ['bail', 'required', 'string', 'regex:/\A(?:[0-9]+(?:\.[0-9]+)?|\.[0-9]+)\z/'],
            'exceptional' => ['required', 'boolean:strict'],
            'shift_id' => ['sometimes', 'integer:strict', 'min:1'],
        ];
    }
}
