<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\Product;
use App\Models\ProductVariant;
use App\Support\CatalogIdentityKey;
use Illuminate\Database\QueryException;
use Illuminate\Validation\ValidationException;

final class CatalogIdentityService
{
    public function product(string $name, int $brandId, ?int $except = null): void
    {
        $key = CatalogIdentityKey::productName($name);
        $query = Product::withTrashed()->where('brand_id', $brandId)
            ->when($except !== null, fn ($q) => $q->where('id', '!=', $except));

        if ((clone $query)->where('normalized_name', $key)->exists()) {
            throw ValidationException::withMessages(['name' => __('This product identity is already reserved.')]);
        }

        foreach ((clone $query)->whereNull('normalized_name')->select(['id', 'name'])->lazyById() as $product) {
            if (CatalogIdentityKey::productName($product->name) === $key) {
                throw ValidationException::withMessages(['name' => __('This product identity is already reserved.')]);
            }
        }
    }

    public function code(string $field, ?string $value, string $errorField, ?int $except = null): void
    {
        if ($value === null) {
            return;
        }

        $key = CatalogIdentityKey::code($value);
        $column = $field . '_key';
        $query = ProductVariant::query()->when($except !== null, fn ($q) => $q->where('id', '!=', $except));
        if ((clone $query)->where($column, $key)->exists()) {
            throw ValidationException::withMessages([$errorField => __('This code is already reserved.')]);
        }

        foreach ((clone $query)->whereNull($column)->whereNotNull($field)->select(['id', $field])->lazyById() as $variant) {
            if (CatalogIdentityKey::code($variant->{$field}) === $key) {
                throw ValidationException::withMessages([$errorField => __('This code is already reserved.')]);
            }
        }
    }

    /** @param array<'name'|'identifier'|'barcode', string> $fields */
    public function translate(QueryException $exception, array $fields): never
    {
        $info = $exception->errorInfo;
        $driverCode = (int) ($info[1] ?? 0);
        $message = (string) ($info[2] ?? '');
        $constraints = [
            'name' => ['products_brand_normalized_name_unique', 'products.brand_id, products.normalized_name'],
            'identifier' => ['product_variants_identifier_key_unique', 'product_variants.identifier_key'],
            'barcode' => ['product_variants_barcode_key_unique', 'product_variants.barcode_key'],
        ];

        foreach ($fields as $field => $errorField) {
            [$index, $columns] = $constraints[$field];
            if (($driverCode === 1062 && preg_match('/for key [\'`](?:[^\'`]+\\.)?' . preg_quote($index, '/') . '[\'`]/', $message))
                || (in_array($driverCode, [19, 2067], true) && $message === 'UNIQUE constraint failed: ' . $columns)) {
                throw ValidationException::withMessages([$errorField => __('This value is already reserved.')]);
            }
        }

        throw $exception;
    }
}
