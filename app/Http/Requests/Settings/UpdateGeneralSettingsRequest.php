<?php

declare(strict_types=1);

namespace App\Http\Requests\Settings;

use Illuminate\Validation\Rule;

final class UpdateGeneralSettingsRequest extends SettingsUpdateRequest
{
    /**
     * @return array<string, list<\Illuminate\Validation\Rules\In|string>>
     */
    public function rules(): array
    {
        return [
            'business_name' => ['required', 'string', 'max:100'],
            'business_address' => ['nullable', 'string', 'max:500'],
            'business_phone' => ['nullable', 'string', 'max:30'],
            'timezone' => ['required', 'string', Rule::in(timezone_identifiers_list())],
            'date_format' => ['required', 'string', Rule::in(['YYYY-MM-DD', 'DD/MM/YYYY', 'MM/DD/YYYY', 'DD-MM-YYYY'])],
            'datetime_format' => ['required', 'string', Rule::in(['YYYY-MM-DD HH:mm', 'DD/MM/YYYY HH:mm', 'MM/DD/YYYY HH:mm', 'DD-MM-YYYY HH:mm'])],
        ];
    }
}
