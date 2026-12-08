<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\Product;
use App\Models\ProductOption;
use App\Models\ProductOptionValue;
use App\Models\ProductVariant;
use App\Models\ProductVariantOptionValue;
use Exception;
use Illuminate\Database\QueryException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;

final class ProductVariantService
{
    private const VARIANT_UPDATE_FIELDS = [
        'identifier',
        'price',
        'barcode',
        'purchase_price',
        'margin_type',
        'margin_value',
        'minimum_stock_level',
        'has_expiration',
        'status',
    ];

    private const PRICING_FIELDS = [
        'margin_type',
        'margin_value',
        'price',
    ];

    private const INVENTORY_POLICY_FIELDS = [
        'minimum_stock_level',
        'has_expiration',
    ];

    public function __construct(
        private readonly CatalogIdentityService $identity,
        private readonly CatalogHistoryService $history,
    ) {}

    /**
     * Generate variants from options data using Cartesian product.
     *
     * Only allowed when the product has exactly one variant (the default) with no option values.
     * The first combination is assigned to the existing default variant.
     *
     * @param  array<int, array{name: string, values: array<int, string>}>  $optionsData
     */
    public function generateVariants(Product $product, array $optionsData): void
    {
        DB::transaction(function () use ($product, $optionsData): void {
            $product = Product::query()->lockForUpdate()->findOrFail($product->id);
            $history = $this->history;
            $variants = $history->lockVariants($product);

            $defaultVariant = $variants->first();

            if ($variants->count() !== 1 || $defaultVariant === null || $defaultVariant->values()->exists()
                || $product->options()->exists() || $defaultVariant->units()->exists()
                || $defaultVariant->catalogEntries()->exists() || $history->hasOperations($variants)) {
                throw new InvalidArgumentException('Cannot generate variants for this product.');
            }

            $valueIdArrays = [];

            foreach ($optionsData as $optionData) {
                $option = ProductOption::create([
                    'product_id' => $product->id,
                    'name' => $optionData['name'],
                ]);

                $createdValueIds = [];

                foreach ($optionData['values'] as $value) {
                    $createdValueIds[] = ProductOptionValue::create([
                        'product_option_id' => $option->id,
                        'value' => $value,
                    ])->id;
                }

                $valueIdArrays[] = $createdValueIds;
            }

            $combinations = $this->cartesianProduct($valueIdArrays);

            $defaultVariant->values()->sync($combinations[0]);

            foreach (array_slice($combinations, 1) as $combination) {
                $variant = ProductVariant::create([
                    'product_id' => $product->id,
                    'identifier' => null,
                    'barcode' => null,
                    'price' => $defaultVariant->price,
                    'status' => 'active',
                ]);

                $variant->values()->sync($combination);
            }
        });
    }

    /**
     * Create options and variants from frontend-submitted data.
     *
     * Creates ProductOption + ProductOptionValue records, builds a name-to-ID
     * lookup map, then creates each variant with its specific price/barcode.
     *
     * @param  array<int, array{name: string, values: array<int, string>}>  $optionsData
     * @param  array<int, array{option_values: array<string, string>, identifier?: string|null, price?: float|int, barcode?: string|null, pending_media_ids?: array<int, int>}>  $variantsData
     * @param  array<int, int>  $pendingMediaMap  Mapping of pending_media_uploads.id → media.id
     * @return array<int, ProductVariant>
     */
    public function createVariantsFromData(Product $product, array $optionsData, array $variantsData, array $pendingMediaMap = []): array
    {
        return DB::transaction(function () use ($product, $optionsData, $variantsData, $pendingMediaMap): array {
            $valueLookup = [];
            $createdVariants = [];

            foreach ($optionsData as $optionData) {
                $option = ProductOption::create([
                    'product_id' => $product->id,
                    'name' => $optionData['name'],
                ]);

                $valueLookup[$optionData['name']] = [];

                foreach ($optionData['values'] as $value) {
                    $created = ProductOptionValue::create([
                        'product_option_id' => $option->id,
                        'value' => $value,
                    ]);
                    $valueLookup[$optionData['name']][$value] = $created->id;
                }
            }

            foreach ($variantsData as $index => $variantData) {
                $optionValueIds = [];

                foreach ($variantData['option_values'] as $optionName => $valueString) {
                    $optionValueIds[] = $valueLookup[$optionName][$valueString];
                }

                try {
                    $variant = ProductVariant::create([
                        'product_id' => $product->id,
                        'identifier' => $variantData['identifier'] ?? null,
                        'barcode' => $variantData['barcode'] ?? null,
                        'price' => $variantData['price'] ?? 0,
                        'status' => 'active',
                    ]);
                } catch (QueryException $exception) {
                    $this->identity->translate($exception, [
                        'identifier' => "variants.{$index}.identifier",
                        'barcode' => "variants.{$index}.barcode",
                    ]);
                }
                $createdVariants[$index] = $variant;

                $variant->values()->sync($optionValueIds);

                if (! empty($variantData['pending_media_ids']) && ! empty($pendingMediaMap)) {
                    $mediaIds = [];
                    foreach ($variantData['pending_media_ids'] as $pendingId) {
                        if (isset($pendingMediaMap[$pendingId])) {
                            $mediaIds[] = $pendingMediaMap[$pendingId];
                        }
                    }

                    if (! empty($mediaIds)) {
                        $this->syncVariantImages($variant, $mediaIds);
                    }
                }
            }

            return $createdVariants;
        });
    }

    /**
     * Manually create a single variant with specific option values.
     *
     * @param  array<string, mixed>  $data
     */
    public function storeManual(Product $product, array $data): ProductVariant
    {
        return DB::transaction(function () use ($product, $data): ProductVariant {
            $product = Product::query()->lockForUpdate()->findOrFail($product->id);
            $valueIds = $data['option_value_ids'];
            $this->validateCurrentCombinations($product, [$valueIds], false);

            $identity = $this->identity;
            foreach (['identifier', 'barcode'] as $field) {
                $identity->code($field, $data[$field] ?? null, $field);
            }

            return $this->insertManualVariant($product, $valueIds, $data);
        });
    }

    /**
     * The caller holds the product lock and owns the transaction.
     *
     * @param  array<int, array{option_value_ids: array<int, int|string>}>  $entries
     */
    public function storePending(Product $product, array $entries): void
    {
        $combinations = array_map(fn (array $entry): array => $entry['option_value_ids'], $entries);
        $this->validateCurrentCombinations($product, $combinations, true);

        foreach ($combinations as $ids) {
            $this->insertManualVariant($product, $ids, []);
        }
    }

    /**
     * Update variant fields. The selling price is stored as provided; auto-calculation
     * from purchase price and margin is handled entirely on the frontend.
     *
     * @param  array<string, mixed>  $data
     */
    public function update(ProductVariant $variant, array $data): ProductVariant
    {
        return DB::transaction(function () use ($variant, $data): ProductVariant {
            $variants = ProductVariant::query()
                ->where('product_id', $variant->product_id)
                ->orderBy('id')
                ->lockForUpdate()
                ->get();

            /** @var ProductVariant $sourceVariant */
            $sourceVariant = $variants->firstOrFail(fn (ProductVariant $candidate): bool => $candidate->is($variant));
            if (array_key_exists('reference_id', $data) && $data['reference_id'] !== $sourceVariant->replacement_cost_event_id) {
                throw new InvalidArgumentException('The replacement cost changed. Reload the page before saving pricing.');
            }
            if (array_key_exists('pricing_catalog_id', $data) && $data['pricing_catalog_id'] !== null && $data['pricing_catalog_id'] !== $sourceVariant->pricing_catalog_id) {
                app(ReplacementCostService::class)->select($sourceVariant, (int) $data['pricing_catalog_id'], auth()->user() ?? throw new InvalidArgumentException('Authentication required.'));
            }
            $updateData = collect($data)->only(self::VARIANT_UPDATE_FIELDS)->toArray();

            $identity = $this->identity;
            foreach (['identifier', 'barcode'] as $field) {
                if (array_key_exists($field, $updateData)) {
                    $identity->code($field, $updateData[$field], $field, $sourceVariant->id);
                }
            }
            try {
                $sourceVariant->update($updateData);
            } catch (QueryException $exception) {
                $identity->translate($exception, ['identifier' => 'identifier', 'barcode' => 'barcode']);
            }

            $replicatedFields = [];
            if ($data['replicate_pricing'] ?? false) {
                $replicatedFields = [...$replicatedFields, ...self::PRICING_FIELDS];
            }

            if ($data['replicate_inventory_policy'] ?? false) {
                $replicatedFields = [...$replicatedFields, ...self::INVENTORY_POLICY_FIELDS];
            }

            if ($replicatedFields !== []) {
                $replicationData = collect($data)->only($replicatedFields)->toArray();

                $variants
                    ->reject(fn (ProductVariant $sibling): bool => $sibling->is($sourceVariant))
                    ->each(function (ProductVariant $sibling) use ($replicationData): void {
                        $sibling->fill($replicationData);

                        if ($sibling->isDirty()) {
                            $sibling->save();
                        }
                    });
            }

            return $sourceVariant->refresh();
        });
    }

    /**
     * Hard delete a variant. Blocked if catalog entries exist.
     */
    public function destroy(ProductVariant $variant): void
    {
        if ($variant->vendors()->exists()) {
            throw new Exception('Cannot delete variant: it has associated catalog entries.');
        }

        DB::transaction(fn () => $variant->delete());
    }

    /**
     * Check if a variant with the exact same set of option value IDs already exists.
     *
     * @param  array<int, int>  $valueIds
     */
    public function isDuplicateCombination(Product $product, array $valueIds, ?int $excludeVariantId = null): bool
    {
        $combinationSize = count($valueIds);

        if ($combinationSize === 0) {
            return false;
        }

        return $product->variants()
            ->when($excludeVariantId, fn ($q) => $q->where('id', '!=', $excludeVariantId))
            ->whereHas(
                'values',
                fn ($q) => $q->whereIn('product_option_values.id', $valueIds),
                '=',
                $combinationSize,
            )
            ->whereDoesntHave('values', fn ($q) => $q->whereNotIn('product_option_values.id', $valueIds))
            ->exists();
    }

    /**
     * Sync media IDs on the variant's image pivot with position.
     *
     * @param  array<int, int>  $mediaIds
     */
    public function syncVariantImages(ProductVariant $variant, array $mediaIds): void
    {
        $syncData = [];

        foreach ($mediaIds as $index => $mediaId) {
            $syncData[$mediaId] = ['position' => $index];
        }

        $variant->images()->sync($syncData);
    }

    /**
     * Get variant images, falling back to product media if none are associated.
     *
     * @return Collection<int, \Spatie\MediaLibrary\MediaCollections\Models\Media>
     */
    public function getVariantImages(ProductVariant $variant): Collection
    {
        $variant->load('images');

        if ($variant->images->isNotEmpty()) {
            return $variant->images;
        }

        $product = $variant->product()->firstOrFail();

        return $product->getMedia('images');
    }

    public function canAddProductOption(Product $product): bool
    {
        if ($this->hasConfiguredVariants($product)) {
            return false;
        }

        return $product->options()->exists()
            || (! $this->hasConversionConfiguration($product) && ! $this->history->productHasOperations($product));
    }

    /**
     * Create an option with its values.
     *
     * @param  array<string, mixed>  $data
     */
    public function storeOption(Product $product, array $data): ProductOption
    {
        return DB::transaction(function () use ($product, $data): ProductOption {
            $product = Product::query()->lockForUpdate()->findOrFail($product->id);
            $variants = $this->history->lockVariants($product);

            if ($this->hasConfiguredVariants($product)) {
                throw new InvalidArgumentException('Cannot add an option once configured variants exist.');
            }

            if (! $product->options()->exists() && (
                $this->hasConversionConfiguration($product) || $this->history->hasOperations($variants)
            )) {
                throw new InvalidArgumentException('Cannot add an option to a product with operations, additional units, or supplier offers.');
            }

            $option = ProductOption::create([
                'product_id' => $product->id,
                'name' => $data['name'],
            ]);

            foreach ($data['values'] as $value) {
                ProductOptionValue::create([
                    'product_option_id' => $option->id,
                    'value' => $value,
                ]);
            }

            return $option->load('values');
        });
    }

    /**
     * Rename an option.
     */
    public function updateOption(ProductOption $option, string $name): ProductOption
    {
        $option->update(['name' => $name]);

        return $option->refresh();
    }

    /**
     * Delete an option. CASCADE removes values and variant pivot rows.
     */
    public function destroyOption(Product $product, ProductOption $option): void
    {
        DB::transaction(function () use ($product, $option): void {
            $product = Product::query()->lockForUpdate()->findOrFail($product->id);
            $option = $product->options()->lockForUpdate()->findOrFail($option->id);
            $values = $option->values()->orderBy('id')->lockForUpdate()->get();
            $references = ProductVariantOptionValue::query()
                ->whereIn('product_option_value_id', $values->modelKeys())
                ->orderBy('product_option_value_id')->orderBy('product_variant_id')
                ->lockForUpdate()->get();
            if ($references->isNotEmpty()) {
                throw new InvalidArgumentException('This option is now in use.');
            }
            $option->delete();
        });
    }

    /**
     * Create a single option value.
     */
    public function storeOptionValue(ProductOption $option, string $value): ProductOptionValue
    {
        return ProductOptionValue::create([
            'product_option_id' => $option->id,
            'value' => $value,
        ]);
    }

    /**
     * Delete an option value. Blocked if used by any variant.
     */
    public function destroyOptionValue(Product $product, ProductOption $option, ProductOptionValue $value, bool $requireRemainingValue = false): void
    {
        DB::transaction(function () use ($product, $option, $value, $requireRemainingValue): void {
            $product = Product::query()->lockForUpdate()->findOrFail($product->id);
            $option = $product->options()->lockForUpdate()->findOrFail($option->id);
            $value = $option->values()->lockForUpdate()->findOrFail($value->id);

            // Locking reads see committed changes even inside an older repeatable-read transaction.
            $references = ProductVariantOptionValue::query()
                ->where('product_option_value_id', $value->id)
                ->lockForUpdate()
                ->get();
            if ($references->isNotEmpty()) {
                throw new InvalidArgumentException('This option value is now in use.');
            }

            if ($requireRemainingValue && $option->values()
                ->whereKeyNot($value->id)
                ->lockForUpdate()
                ->first() === null) {
                throw new InvalidArgumentException('At least one saved option value must remain.');
            }

            $value->delete();
        });
    }

    /**
     * @param  array<int, array<int, int|string>>  $combinations
     */
    private function validateCurrentCombinations(Product $product, array $combinations, bool $pending): void
    {
        $options = $product->options()->orderBy('id')->lockForUpdate()->get();
        $values = ProductOptionValue::query()
            ->whereIn('product_option_id', $options->modelKeys())
            ->orderBy('product_option_id')->orderBy('id')->lockForUpdate()->get()->keyBy('id');
        $variants = $this->history->lockVariants($product);
        $references = ProductVariantOptionValue::query()
            ->whereIn('product_variant_id', $variants->modelKeys())
            ->orderBy('product_variant_id')->orderBy('product_option_value_id')
            ->lockForUpdate()->get()->groupBy('product_variant_id');
        $existing = [];
        foreach ($references as $rows) {
            $ids = $rows->pluck('product_option_value_id')->map(fn ($id): int => (int) $id)->all();
            sort($ids);
            $existing[implode(',', $ids)] = true;
        }

        if ($pending && $references->isEmpty() && $variants->isNotEmpty()) {
            $this->validateFirstConfiguration($variants);
        }

        foreach ($combinations as $index => $ids) {
            $ids = array_map(fn ($id): int => (int) $id, $ids);
            $owned = [];
            foreach ($ids as $id) {
                $value = $values->get($id);
                if ($value === null) {
                    $this->combinationError($pending, $index, 'All option values must belong to this product.');
                }
                $owned[] = (int) $value->product_option_id;
            }
            if ($options->isEmpty() || count($ids) !== $options->count()
                || count(array_unique($ids)) !== count($ids)
                || count(array_unique($owned)) !== $options->count()) {
                $this->combinationError($pending, $index, 'Select exactly one value for each product option.');
            }
            sort($ids);
            $key = implode(',', $ids);
            if (isset($existing[$key])) {
                $this->combinationError($pending, $index, 'A variant with this combination of option values already exists.');
            }
            $existing[$key] = true;
        }
    }

    /** @param  \Illuminate\Database\Eloquent\Collection<int, ProductVariant>  $variants */
    private function validateFirstConfiguration(\Illuminate\Database\Eloquent\Collection $variants): void
    {
        try {
            foreach (['product_variant_units', 'catalog'] as $table) {
                $query = DB::table($table)->whereIn('product_variant_id', $variants->modelKeys())->orderBy('product_variant_id')->orderBy('id');
                $driver = DB::connection()->getDriverName();
                $query->lock($driver === 'mysql' ? 'for update nowait' : true);
                if ($query->first(['id']) !== null) {
                    throw ValidationException::withMessages(['pending_variants' => __('Cannot configure a product with operations, additional units, or supplier offers.')]);
                }
            }
        } catch (QueryException $exception) {
            if (DB::connection()->getDriverName() === 'mysql' && (int) ($exception->errorInfo[1] ?? 0) === 3572) {
                throw ValidationException::withMessages(['pending_variants' => __('Product configuration is being changed. Please retry saving.')]);
            }

            throw $exception;
        }
        if ($this->history->hasOperations($variants)) {
            throw ValidationException::withMessages(['pending_variants' => __('Cannot configure a product with operations, additional units, or supplier offers.')]);
        }
    }

    private function combinationError(bool $pending, int $index, string $message): never
    {
        if ($pending) {
            throw ValidationException::withMessages(["pending_variants.{$index}.option_value_ids" => __($message)]);
        }

        throw new InvalidArgumentException($message);
    }

    /**
     * @param  array<int, int|string>  $valueIds
     * @param  array<string, mixed>  $data
     */
    private function insertManualVariant(Product $product, array $valueIds, array $data): ProductVariant
    {
        try {
            $variant = ProductVariant::create([
                'product_id' => $product->id,
                'identifier' => $data['identifier'] ?? null,
                'barcode' => $data['barcode'] ?? null,
                'price' => $data['price'] ?? 0,
                'status' => $data['status'] ?? 'active',
            ]);
        } catch (QueryException $exception) {
            $this->identity->translate($exception, ['identifier' => 'identifier', 'barcode' => 'barcode']);
        }
        $variant->values()->sync($valueIds);

        return $variant;
    }

    private function hasConfiguredVariants(Product $product): bool
    {
        return $product->variants()->whereHas('values')->exists();
    }

    private function hasConversionConfiguration(Product $product): bool
    {
        return $product->variants()->where(function ($query): void {
            $query->whereHas('units')->orWhereHas('catalogEntries');
        })->exists();
    }

    /**
     * Compute the Cartesian product of arrays.
     *
     * @param  array<int, array<int, int>>  $arrays
     * @return array<int, array<int, int>>
     */
    private function cartesianProduct(array $arrays): array
    {
        $result = [[]];

        foreach ($arrays as $values) {
            $append = [];

            foreach ($result as $product) {
                foreach ($values as $value) {
                    $append[] = [...$product, $value];
                }
            }

            $result = $append;
        }

        return $result;
    }
}
