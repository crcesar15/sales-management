<?php

declare(strict_types=1);

namespace App\Http\Requests\Customers;

use App\Enums\PermissionsEnum;
use Illuminate\Foundation\Http\FormRequest;

final class QuickCreateAvailabilityRequest extends FormRequest
{
    public function authorize(): bool
    {
        $user = $this->user();

        return $user !== null
            && $user->can(PermissionsEnum::CUSTOMERS_VIEW->value)
            && $user->can(PermissionsEnum::CUSTOMERS_CREATE->value);
    }

    /**
     * @return array<string, list<string>>
     */
    public function rules(): array
    {
        return [
            'tax_id' => ['required', 'string', 'max:50'],
        ];
    }
}
