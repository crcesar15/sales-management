<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\Batch;
use App\Models\Brand;
use App\Models\Category;
use App\Models\ProductVariant;
use App\Models\Store;
use App\Models\User;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\Relation;

final class ProductGalleryService
{
    public function __construct(private readonly SaleAccessService $saleAccess) {}

    /** @return LengthAwarePaginator<int, ProductVariant> */
    public function list(User $actor, string $filter, ?int $brandId, ?int $categoryId, bool $available): LengthAwarePaginator
    {
        $stores = $this->saleAccess->activeStores($actor, pos: true)->select('stores.id');

        return $this->visibleQuery($stores)
            ->when($filter !== '', function (Builder $query) use ($filter): void {
                $query->where(function (Builder $query) use ($filter): void {
                    $query->whereHas('product', fn (Builder $productQuery) => $productQuery->where('name', 'like', "%{$filter}%"))
                        ->orWhereHas('values', fn (Builder $valueQuery) => $valueQuery->where('value', 'like', "%{$filter}%"))
                        ->orWhere('identifier', 'like', "%{$filter}%")
                        ->orWhere('barcode', 'like', "%{$filter}%");
                });
            })
            ->when($brandId !== null, fn (Builder $query) => $query->whereHas('product', fn (Builder $productQuery) => $productQuery->whereKey($brandId)))
            ->when(
                $categoryId !== null,
                fn (Builder $query) => $query->whereHas('product.categories', fn (Builder $categoryQuery) => $categoryQuery->whereKey($categoryId)),
            )
            ->when($available, fn (Builder $query) => $query->whereHas(
                Relation::noConstraintsForRelation((new ProductVariant)->batches(...)),
                fn (Builder $batches) => $this->availableBatchConstraint($batches, $stores),
            ))
            ->orderBy('products.name')
            ->orderBy('product_variants.identifier')
            ->orderBy('product_variants.id')
            ->paginate(24)
            ->withQueryString();
    }

    public function find(User $actor, int $variantId): ProductVariant
    {
        $stores = $this->saleAccess->activeStores($actor, pos: true)->select('stores.id');

        return $this->visibleQuery($stores, detail: true)
            ->with(['storeLocations' => fn ($locations) => $locations->whereIn('store_id', $stores)->with('store')])
            ->whereKey($variantId)
            ->firstOrFail();
    }

    /**
     * @return array{brands: array<int, array{id: int, name: string}>, categories: array<int, array{id: int, name: string}>}
     */
    public function filterOptions(): array
    {
        return [
            'brands' => Brand::query()
                ->whereHas('products', function (Builder $productQuery): void {
                    $productQuery
                        ->where('status', 'active')
                        ->whereHas('variants', fn (Builder $variantQuery) => $variantQuery->where('status', 'active'));
                })
                ->orderBy('name')
                ->get(['id', 'name'])
                ->map(fn (Brand $brand) => ['id' => $brand->id, 'name' => $brand->name])
                ->all(),
            'categories' => Category::query()
                ->whereHas('products', function (Builder $productQuery): void {
                    $productQuery
                        ->where('status', 'active')
                        ->whereHas('variants', fn (Builder $variantQuery) => $variantQuery->where('status', 'active'));
                })
                ->orderBy('name')
                ->get(['id', 'name'])
                ->map(fn (Category $category) => ['id' => $category->id, 'name' => $category->name])
                ->all(),
        ];
    }

    /**
     * @param  Builder<Store>  $stores
     * @return Builder<ProductVariant>
     */
    private function visibleQuery(Builder $stores, bool $detail = false): Builder
    {
        $relations = ['product.brand', 'product.measurementUnit', 'product.media', 'values.option', 'images'];

        if ($detail) {
            $relations[] = 'product.categories';
            $relations[] = 'activeSaleUnits';
        }

        return ProductVariant::query()
            ->select('product_variants.*')
            ->join('products', 'products.id', '=', 'product_variants.product_id')
            ->with($relations)
            ->withExists(['batches as is_available' => fn (Builder $batches) => $this->availableBatchConstraint($batches, $stores)])
            ->where('product_variants.status', 'active')
            ->where('products.status', 'active');
    }

    /**
     * @param  Builder<Batch>  $batchQuery
     * @param  Builder<Store>  $stores
     */
    private function availableBatchConstraint(Builder $batchQuery, Builder $stores): void
    {
        $batchQuery->whereIn('store_id', $stores)
            ->active()
            ->where('remaining_quantity', '>', 0)
            ->withinExpiry();
    }
}
