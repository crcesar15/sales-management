<?php

declare(strict_types=1);

namespace App\Http\Requests\Products;

use App\Enums\PermissionsEnum;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

final class UpdateProductRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can(PermissionsEnum::PRODUCTS_MANAGE->value) ?? false;
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'name' => ['sometimes', 'required', 'string', 'max:255'],
            'description' => ['nullable', 'string'],
            'brand_id' => ['sometimes', 'required', 'exists:brands,id'],
            'measurement_unit_id' => ['sometimes', 'required', 'exists:measurement_units,id'],
            'status' => ['sometimes', 'in:active,inactive,archived'],
            'categories_ids' => ['sometimes', 'required', 'array', 'min:1'],
            'categories_ids.*' => ['exists:categories,id'],
            'pending_media_ids' => ['nullable', 'array'],
            'pending_media_ids.*' => ['exists:pending_media_uploads,id,user_id,' . $this->user()?->id],
            'remove_media_ids' => ['nullable', 'array'],
            'remove_media_ids.*' => ['exists:media,id'],
            'pending_variants' => ['sometimes', 'array', 'list'],
            'pending_variants.*' => ['required', 'array:option_value_ids'],
            'pending_variants.*.option_value_ids' => ['required', 'array', 'list', 'min:1'],
            'pending_variants.*.option_value_ids.*' => ['required', 'integer', 'exists:product_option_values,id'],
        ];
    }

    public function withValidator(\Illuminate\Contracts\Validation\Validator $validator): void
    {
        $validator->after(function ($validator): void {
            $entries = $this->input('pending_variants');
            if (! is_array($entries)) {
                return;
            }

            foreach ($entries as $index => $entry) {
                $ids = is_array($entry) ? ($entry['option_value_ids'] ?? null) : null;
                if (! is_array($ids)) {
                    continue;
                }
                $seen = [];
                foreach ($ids as $position => $id) {
                    if (! is_int($id) && ! (is_string($id) && preg_match('/^-?\d+$/D', $id))) {
                        continue;
                    }
                    $normalized = (int) $id;
                    if (in_array($normalized, $seen, true)) {
                        $validator->errors()->add("pending_variants.{$index}.option_value_ids.{$position}", __('Each option value must be distinct.'));
                    }
                    $seen[] = $normalized;
                }
            }
        });
    }
}
