<?php

declare(strict_types=1);

namespace App\Http\Requests\Settings;

use DateTimeZone;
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
            'timezone_confirmation' => ['sometimes', 'required', 'array:from,to,version'],
            'timezone_confirmation.from' => ['required_with:timezone_confirmation', 'string', Rule::in(DateTimeZone::listIdentifiers(DateTimeZone::ALL_WITH_BC))],
            'timezone_confirmation.to' => ['required_with:timezone_confirmation', 'string', Rule::in(timezone_identifiers_list())],
            'timezone_confirmation.version' => ['required_with:timezone_confirmation', 'integer:strict', 'min:0'],
            'date_format' => ['required', 'string', Rule::in(['YYYY-MM-DD', 'DD/MM/YYYY', 'MM/DD/YYYY', 'DD-MM-YYYY'])],
            'datetime_format' => ['required', 'string', Rule::in(['YYYY-MM-DD HH:mm', 'DD/MM/YYYY HH:mm', 'MM/DD/YYYY HH:mm', 'DD-MM-YYYY HH:mm'])],
        ];
    }
}
