<?php

declare(strict_types=1);

namespace App\Http\Requests\Settings;

use App\Enums\PermissionsEnum;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

abstract class SettingsUpdateRequest extends FormRequest
{
    /** @return array<string, mixed> */
    abstract public function rules(): array;

    final public function authorize(): bool
    {
        return $this->user()?->can(PermissionsEnum::SETTINGS_MANAGE->value) ?? false;
    }

    final public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            if ($this->isJson() && ! is_object(json_decode($this->getContent()))) {
                $validator->errors()->add('body', 'The JSON body must be a valid object.');

                return;
            }

            $body = $this->isJson() ? $this->json()->all() : $this->request->all();

            foreach ($this->all() as $key => $value) {
                if (array_key_exists($key, $this->rules())) {
                    continue;
                }

                if (in_array($key, ['_token', '_method'], true)
                    && array_key_exists($key, $body)
                    && is_string($value)
                    && ($key !== '_method' || mb_strtoupper($value) === 'PUT')) {
                    continue;
                }

                $validator->errors()->add((string) $key, 'This setting is not supported for this operation.');
            }
        });
    }
}
