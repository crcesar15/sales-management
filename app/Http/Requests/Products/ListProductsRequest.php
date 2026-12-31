<?php

declare(strict_types=1);

namespace App\Http\Requests\Products;

use App\Enums\PermissionsEnum;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class ListProductsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can(PermissionsEnum::PRODUCTS_MANAGE->value) ?? false;
    }

    /** @return array<string, array<mixed>> */
    public function rules(): array
    {
        return [
            'filter' => ['nullable', 'string'],
            'status' => ['present', 'string'],
            'brand_id' => ['nullable', 'integer', 'min:1'],
            'category_id' => ['nullable', 'integer', 'min:1'],
            'order_by' => ['required', 'string', Rule::in(['name', 'status', 'created_at', 'updated_at'])],
            'order_direction' => ['required', 'string', Rule::in(['asc', 'desc'])],
            'per_page' => ['required', 'integer', Rule::in([15, 25, 50, 100])],
            'page' => ['required', 'integer', 'min:1'],
        ];
    }

    protected function prepareForValidation(): void
    {
        $filter = $this->query('filter');
        $status = $this->query('status', 'all');
        $orderBy = $this->query('order_by', 'name');
        $direction = $this->query('order_direction', 'asc');
        $perPage = $this->positiveInteger($this->query('per_page'));

        $this->merge([
            'filter' => is_string($filter) ? ($filter ?: null) : null,
            'status' => is_string($status) ? $status : 'all',
            'brand_id' => $this->positiveInteger($this->query('brand_id')),
            'category_id' => $this->positiveInteger($this->query('category_id')),
            'order_by' => in_array($orderBy, ['name', 'status', 'created_at', 'updated_at'], true) ? $orderBy : 'created_at',
            'order_direction' => is_string($direction) && mb_strtolower($direction) === 'desc' ? 'desc' : 'asc',
            'per_page' => in_array($perPage, [15, 25, 50, 100], true) ? $perPage : 15,
            'page' => $this->positiveInteger($this->query('page')) ?? 1,
        ]);
    }

    private function positiveInteger(mixed $value): ?int
    {
        if (! is_string($value) && ! is_int($value)) {
            return null;
        }

        $integer = filter_var($value, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);

        return $integer === false ? null : $integer;
    }
}
