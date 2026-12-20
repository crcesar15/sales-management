<?php

declare(strict_types=1);

namespace App\Http\Requests\Settings;

use App\Services\MonetaryPrecisionService;
use Illuminate\Validation\Rule;

final class UpdateFinanceSettingsRequest extends SettingsUpdateRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'currency' => ['required', 'string', 'max:5', Rule::in(['USD', 'EUR', 'MXN', 'COP', 'BOB'])],
            'currency_symbol' => ['required', 'string', 'max:5'],
            'decimal_precision' => [
                'required',
                is_string($this->input('decimal_precision')) ? 'integer' : 'integer:strict',
                'min:' . MonetaryPrecisionService::MIN_PRECISION,
                'max:' . MonetaryPrecisionService::MAX_PRECISION,
            ],
        ];
    }
}
