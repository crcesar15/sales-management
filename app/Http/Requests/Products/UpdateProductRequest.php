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
        return $this->user()?->can(PermissionsEnum::PRODUCTS_EDIT->value) ?? false;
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
        ];
    }
}
