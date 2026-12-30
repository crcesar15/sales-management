<?php

declare(strict_types=1);

namespace App\Http\Requests\Customers;

use App\Enums\PermissionsEnum;
use Illuminate\Foundation\Http\FormRequest;

final class RestoreCustomerRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can(PermissionsEnum::CUSTOMERS_EDIT->value) ?? false;
    }

    /** @return array<string, array<int, string>> */
    public function rules(): array
    {
        return [];
    }
}
