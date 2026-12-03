<?php

declare(strict_types=1);

namespace App\Http\Requests\Settings;

final class UpdateTaxSettingsRequest extends SettingsUpdateRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'tax_rate' => ['required', 'numeric', 'min:0', 'max:100'],
        ];
    }
}
