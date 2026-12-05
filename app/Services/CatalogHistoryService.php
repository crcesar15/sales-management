<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\Product;
use App\Models\ProductVariant;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;

final class CatalogHistoryService
{
    private const OPERATION_TABLES = [
        'purchase_order_product',
        'reception_order_product',
        'sales_order_items',
        'batches',
        'stock_adjustments',
        'stock_transfer_items',
    ];

    /** @return Collection<int, ProductVariant> */
    public function lockVariants(Product $product): Collection
    {
        return ProductVariant::query()->where('product_id', $product->id)->orderBy('id')->lockForUpdate()->get();
    }

    /** @param Collection<int, ProductVariant> $variants */
    public function hasOperations(Collection $variants): bool
    {
        $ids = $variants->modelKeys();
        if ($ids === []) {
            return false;
        }

        foreach (self::OPERATION_TABLES as $table) {
            if (DB::table($table)->whereIn('product_variant_id', $ids)->sharedLock()->first(['id']) !== null) {
                return true;
            }
        }

        return false;
    }

    public function productHasOperations(Product $product): bool
    {
        foreach (self::OPERATION_TABLES as $table) {
            if (DB::table($table)->whereIn(
                'product_variant_id',
                ProductVariant::query()->select('id')->where('product_id', $product->id),
            )->exists()) {
                return true;
            }
        }

        return false;
    }
}
