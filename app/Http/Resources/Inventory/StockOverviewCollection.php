<?php

declare(strict_types=1);

namespace App\Http\Resources\Inventory;

use App\Enums\PermissionsEnum;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\ResourceCollection;

final class StockOverviewCollection extends ResourceCollection
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $canManageCatalog = $request->user()?->can(PermissionsEnum::PRODUCTS_MANAGE->value) ?? false;

        return [
            'data' => $this->collection?->map(fn ($variant) => [
                'id' => $variant->id,
                'product_id' => $variant->product_id,
                'product_name' => $variant->product?->name,
                'brand_name' => $variant->product?->brand?->name,
                'name' => $variant->name,
                'identifier' => $variant->identifier,
                'barcode' => $variant->barcode,
                'price' => (float) $variant->price,
                'purchase_price' => $canManageCatalog && $variant->purchase_price !== null ? (float) $variant->purchase_price : null,
                'status' => $variant->status,
                'total_stock' => (int) $variant->stock,
                'minimum_stock_level' => $variant->minimum_stock_level,
                'has_expiration' => $variant->has_expiration,
                'is_low_stock' => $variant->minimum_stock_level !== null
                    ? $variant->stock < $variant->minimum_stock_level
                    : $variant->stock <= 0,
                'values' => $variant->values->map(fn ($v) => [
                    'id' => $v->id,
                    'value' => $v->value,
                    'option_name' => $v->option?->name,
                ]),
                'images' => $variant->images->map(fn ($img) => [
                    'id' => $img->id,
                    'thumb_url' => $img->getUrl('thumb'),
                    'full_url' => $img->getUrl(),
                ]),
                'created_at' => $variant->created_at->toISOString(),
            ]),
            'meta' => [
                'current_page' => $this->resource->currentPage(),
                'last_page' => $this->resource->lastPage(),
                'per_page' => $this->resource->perPage(),
                'total' => $this->resource->total(),
            ],
        ];
    }

    /**
     * @param  array<string, mixed>  $paginated
     * @param  array<string, mixed>  $default
     * @return array<string, mixed>
     */
    public function paginationInformation(Request $request, array $paginated, array $default): array
    {
        return [];
    }
}
