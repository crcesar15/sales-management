<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\Brand;
use App\Models\Category;
use App\Models\MeasurementUnit;
use App\Models\PendingMediaUpload;
use App\Models\Product;
use App\Models\ProductOption;
use App\Models\ProductOptionValue;
use App\Models\ProductVariant;
use App\Support\CatalogIdentityKey;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;

final class ProductService
{
    /**
     * Whitelist of user-facing sort keys mapped to real DB columns.
     * Unknown keys fall back to a safe default column.
     */
    private const SORT_COLUMN_MAP = [
        'name' => 'name',
        'status' => 'status',
        'created_at' => 'created_at',
        'updated_at' => 'updated_at',
    ];

    public function __construct(
        private readonly PendingMediaService $pendingMediaService,
        private readonly ProductVariantService $variantService,
        private readonly CatalogIdentityService $identity,
        private readonly CatalogHistoryService $history,
    ) {}

    /**
     * @return LengthAwarePaginator<int, Product>
     */
    public function list(
        string $status = 'all',
        ?string $filter = null,
        ?int $brandId = null,
        ?int $categoryId = null,
        string $orderBy = 'name',
        string $orderDirection = 'asc',
        int $perPage = 20,
    ): LengthAwarePaginator {
        $sortColumn = self::SORT_COLUMN_MAP[$orderBy] ?? 'created_at';
        $direction = mb_strtolower($orderDirection) === 'desc' ? 'desc' : 'asc';

        return Product::query()
            ->with([
                'brand:id,name',
                'categories:id,name',
                'measurementUnit:id,name',
                'media',
                'variants' => fn ($q) => $q
                    ->select(['id', 'product_id', 'identifier', 'status', 'price', 'stock'])
                    ->with('values.option'),
            ])
            ->withCount('variants')
            ->withSum('variants as stock', 'stock')
            ->withMin('variants as price_min', 'price')
            ->withMax('variants as price_max', 'price')
            ->when($filter, fn ($q) => $q->where('name', 'like', "%{$filter}%"))
            ->when($brandId, fn ($q) => $q->where('brand_id', $brandId))
            ->when($categoryId, fn ($q) => $q->whereHas('categories', fn ($q) => $q->where('categories.id', $categoryId)))
            ->when($status === 'all', fn ($q) => $q->withTrashed())
            ->when($status === 'active', fn ($q) => $q->where('status', 'active'))
            ->when($status === 'inactive', fn ($q) => $q->where('status', 'inactive'))
            ->when($status === 'archived', fn ($q) => $q->onlyTrashed())
            ->orderBy($sortColumn, $direction)
            ->paginate($perPage)
            ->withQueryString();
    }

    public function baseUnitChangeNeedsConversionReview(Product $product): bool
    {
        return $product->variants()->whereHas('units')->exists()
            && $this->history->productHasOperations($product) === false;
    }

    /** @return array<string, mixed> */
    public function editProps(Product $product): array
    {
        $product->load([
            'brand',
            'categories',
            'measurementUnit',
            'media',
            'variants' => fn ($q) => $q->with('values.option'),
            'options.values',
        ]);

        $categories = $product->categories->map(fn ($c) => ['id' => $c->id, 'name' => $c->name]);
        $media = $product->getMedia('images')->map(fn ($m) => [
            'id' => $m->id,
            'thumb_url' => $m->getUrl('thumb'),
            'full_url' => $m->getUrl(),
        ]);
        $variants = $product->variants->map(fn (ProductVariant $variant) => [
            'id' => $variant->id,
            'name' => $variant->name,
            'price' => (float) $variant->price,
            'stock' => $variant->stock,
            'status' => $variant->status,
            'values' => $variant->values->map(fn (ProductOptionValue $value) => [
                'id' => $value->id,
                'value' => $value->value,
                'option_name' => $value->option?->name,
            ])->all(),
        ])->all();
        $options = $product->options->map(fn (ProductOption $option) => [
            'id' => $option->id,
            'name' => $option->name,
            'values' => $option->values->map(fn (ProductOptionValue $value) => [
                'id' => $value->id,
                'value' => $value->value,
            ])->all(),
        ])->all();

        return [
            'baseUnitChangeNeedsConversionReview' => $this->baseUnitChangeNeedsConversionReview($product),
            'canAddProductOption' => $this->variantService->canAddProductOption($product),
            'product' => [
                ...$product->toArray(),
                'brand_id' => $product->brand_id,
                'measurement_unit_id' => $product->measurement_unit_id,
                'categories' => $categories,
                'media' => $media,
                'variants' => $variants,
                'options' => $options,
                'has_variants' => $product->options->isNotEmpty(),
            ],
            'brands' => Brand::orderBy('name')->get(),
            'categories' => Category::orderBy('name')->get(),
            'measurementUnits' => MeasurementUnit::orderBy('name')->get(),
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function create(array $data): Product
    {
        return DB::transaction(function () use ($data): Product {
            $this->validateRequiredFields(
                $data['name'] ?? null,
                $data['brand_id'] ?? null,
                $data['measurement_unit_id'] ?? null,
                $data['categories_ids'] ?? null,
            );
            $identity = $this->identity;
            $identity->product($data['name'], (int) $data['brand_id']);
            $rows = ! empty($data['has_variants']) ? ($data['variants'] ?? []) : [$data];
            $seen = ['identifier' => [], 'barcode' => []];
            foreach ($rows as $index => $row) {
                foreach (['identifier', 'barcode'] as $field) {
                    $value = $row[$field] ?? null;
                    $error = ! empty($data['has_variants']) ? "variants.{$index}.{$field}" : $field;
                    if ($value !== null) {
                        $key = CatalogIdentityKey::code($value);
                        if (in_array($key, $seen[$field], true)) {
                            throw ValidationException::withMessages([$error => __('This code is already reserved.')]);
                        }
                        $seen[$field][] = $key;
                        $identity->code($field, $value, $error);
                    }
                }
            }

            try {
                $product = Product::create([
                    'brand_id' => $data['brand_id'] ?? null,
                    'measurement_unit_id' => $data['measurement_unit_id'] ?? null,
                    'name' => $data['name'],
                    'description' => $data['description'] ?? null,
                    'status' => $data['status'],
                ]);
            } catch (QueryException $exception) {
                $identity->translate($exception, ['name' => 'name']);
            }

            if (isset($data['categories_ids'])) {
                $product->categories()->sync($data['categories_ids']);
            }

            if (! empty($data['has_variants']) && ! empty($data['options']) && ! empty($data['variants'])) {
                $variants = $this->variantService->createVariantsFromData(
                    $product,
                    $data['options'],
                    $data['variants'],
                );
            } else {
                try {
                    $variant = ProductVariant::create([
                        'product_id' => $product->id,
                        'identifier' => $data['identifier'] ?? null,
                        'barcode' => $data['barcode'] ?? null,
                        'price' => $data['price'] ?? 0,
                        'status' => 'active',
                    ]);
                } catch (QueryException $exception) {
                    $identity->translate($exception, ['identifier' => 'identifier', 'barcode' => 'barcode']);
                }
            }

            $pendingMediaMap = [];
            if (! empty($data['pending_media_ids'])) {
                $pendingMediaMap = $this->pendingMediaService->commit($product, $data['pending_media_ids']);
            }
            if (! empty($data['has_variants']) && isset($variants)) {
                foreach ($variants as $index => $variant) {
                    $mediaIds = [];
                    foreach ($data['variants'][$index]['pending_media_ids'] ?? [] as $pendingId) {
                        if (isset($pendingMediaMap[$pendingId])) {
                            $mediaIds[] = $pendingMediaMap[$pendingId];
                        }
                    }
                    if ($mediaIds !== []) {
                        $this->variantService->syncVariantImages($variant, $mediaIds);
                    }
                }
            } elseif (! empty($pendingMediaMap) && isset($variant)) {
                $this->variantService->syncVariantImages($variant, array_values($pendingMediaMap));
            }

            return $product->load(['brand', 'measurementUnit', 'categories', 'media', 'variants']);
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function update(Product $product, array $data): Product
    {
        return DB::transaction(function () use ($product, $data): Product {
            $product = Product::query()->lockForUpdate()->findOrFail($product->id);
            $name = array_key_exists('name', $data) ? $data['name'] : $product->name;
            $brandId = array_key_exists('brand_id', $data) ? $data['brand_id'] : $product->brand_id;
            $unitId = array_key_exists('measurement_unit_id', $data) ? $data['measurement_unit_id'] : $product->measurement_unit_id;
            $categories = array_key_exists('categories_ids', $data) ? $data['categories_ids'] : $product->categories()->pluck('categories.id')->all();
            $this->validateRequiredFields($name, $brandId, $unitId, $categories);
            if ((string) $brandId !== (string) $product->brand_id || (string) $unitId !== (string) $product->measurement_unit_id) {
                $history = $this->history;
                if ($history->hasOperations($history->lockVariants($product))) {
                    $protected = [];
                    if ((string) $brandId !== (string) $product->brand_id) {
                        $protected['brand_id'] = __('Brand and base unit are protected by saved operations.');
                    }
                    if ((string) $unitId !== (string) $product->measurement_unit_id) {
                        $protected['measurement_unit_id'] = __('Brand and base unit are protected by saved operations.');
                    }
                    throw ValidationException::withMessages($protected);
                }
            }
            $identity = $this->identity;
            $identity->product($name, (int) $brandId, $product->id);
            if (! empty($data['pending_variants'])) {
                $this->validateStagedMedia($product, $data);
                $this->variantService->storePending($product, $data['pending_variants']);
            }
            try {
                $product->update([
                    'brand_id' => $data['brand_id'] ?? $product->brand_id,
                    'measurement_unit_id' => $data['measurement_unit_id'] ?? $product->measurement_unit_id,
                    'name' => $data['name'] ?? $product->name,
                    'description' => $data['description'] ?? $product->description,
                    'status' => $data['status'] ?? $product->status,
                ]);
            } catch (QueryException $exception) {
                $identity->translate($exception, ['name' => 'name']);
            }

            if (array_key_exists('categories_ids', $data)) {
                $product->categories()->sync($data['categories_ids'] ?? []);
            }

            if (! empty($data['pending_media_ids'])) {
                $this->pendingMediaService->commit($product, $data['pending_media_ids']);
            }

            if (! empty($data['remove_media_ids'])) {
                foreach ($data['remove_media_ids'] as $mediaId) {
                    $product->deleteMedia($mediaId);
                }
            }

            if (empty($data['has_variants']) && empty($data['pending_variants'])) {
                $defaultVariant = $product->variants()->first();
                $freshProduct = $product->fresh();
                if ($defaultVariant && $freshProduct) {
                    $currentMediaIds = $freshProduct->getMedia('images')->pluck('id')->toArray();
                    $this->variantService->syncVariantImages($defaultVariant, $currentMediaIds);

                }
            }

            return $product->load(['brand', 'measurementUnit', 'categories', 'media', 'variants']);
        });
    }

    public function delete(Product $product): void
    {
        if ($product->hasActiveVariants()) {
            throw new InvalidArgumentException('Cannot delete product: it has active variants.');
        }

        DB::transaction(fn () => $product->delete());
    }

    public function restore(int $id): void
    {
        DB::transaction(function () use ($id): void {
            Product::withTrashed()->findOrFail($id)->restore();
        });
    }

    /** @param array<string, mixed> $data */
    private function validateStagedMedia(Product $product, array $data): void
    {
        $pendingIds = $data['pending_media_ids'] ?? [];
        $removeIds = $data['remove_media_ids'] ?? [];
        $errors = [];
        foreach (['pending_media_ids' => $pendingIds, 'remove_media_ids' => $removeIds] as $field => $ids) {
            $seen = [];
            foreach ($ids as $index => $id) {
                $id = (int) $id;
                if (isset($seen[$id])) {
                    $errors["{$field}.{$index}"] = __('Each media item may be selected only once.');
                }
                $seen[$id] = true;
            }
        }

        $pending = PendingMediaUpload::query()->where('user_id', auth()->id())
            ->whereIn('id', $pendingIds)->orderBy('id')->lockForUpdate()->get()->keyBy('id');
        $availablePending = [];
        foreach ($pending as $upload) {
            $availablePending[$upload->id] = $upload->media()
                ->where('collection_name', 'temp')->orderBy('id')->lockForUpdate()->first(['id']) !== null;
        }
        $media = $product->media()->whereIn('id', $removeIds)->orderBy('id')->lockForUpdate()->get()->keyBy('id');
        foreach ($pendingIds as $index => $id) {
            if (! ($availablePending[(int) $id] ?? false)) {
                $errors["pending_media_ids.{$index}"] = __('The selected media is no longer available.');
            }
        }
        foreach ($removeIds as $index => $id) {
            if (! $media->has((int) $id)) {
                $errors["remove_media_ids.{$index}"] = __('The selected media is no longer available.');
            }
        }
        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }
    }

    private function validateRequiredFields(mixed $name, mixed $brandId, mixed $unitId, mixed $categories): void
    {
        $errors = [];
        if (is_string($name) === false || CatalogIdentityKey::productName($name) === '') {
            $errors['name'] = __('The name field is required.');
        }
        if ($brandId === null || Brand::query()->whereKey($brandId)->exists() === false) {
            $errors['brand_id'] = __('A valid brand is required.');
        }
        if ($unitId === null || MeasurementUnit::query()->whereKey($unitId)->exists() === false) {
            $errors['measurement_unit_id'] = __('A valid base unit is required.');
        }
        if (is_array($categories) === false || $categories === [] || Category::query()->whereKey($categories)->count() !== count(array_unique($categories))) {
            $errors['categories_ids'] = __('At least one valid category is required.');
        }
        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }
    }
}
