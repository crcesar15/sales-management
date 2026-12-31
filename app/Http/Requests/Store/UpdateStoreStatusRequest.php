<?php

declare(strict_types=1);

namespace App\Http\Requests\Store;

use App\Enums\PermissionsEnum;
use Illuminate\Foundation\Http\FormRequest;

final class UpdateStoreStatusRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can(PermissionsEnum::STORE_EDIT->value) ?? false;
    }

    /** @return array<string, list<string>> */
    public function rules(): array
    {
        return [
            'status' => ['required', 'string', 'in:active,inactive'],
        ];
    }
}
