<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Enums\PermissionsEnum;
use App\Http\Requests\Inventory\ShowInventoryRequest;
use App\Http\Requests\Inventory\UpdateVariantDetailRequest;
use App\Http\Requests\Inventory\UpdateVariantLocationsRequest;
use App\Http\Resources\Inventory\StockOverviewCollection;
use App\Models\Brand;
use App\Models\Category;
use App\Models\MeasurementUnit;
use App\Models\ProductVariant;
use App\Models\Store;
use App\Services\PriceReviewService;
use App\Services\ProductVariantService;
use App\Services\ReportingScopeService;
use App\Services\StockService;
use App\Services\VariantLocationService;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response as InertiaResponse;
use InvalidArgumentException;

final class InventoryController extends Controller
{
    private readonly StockService $stockService;

    private readonly ProductVariantService $variantService;

    public function __construct(StockService $stockService, ProductVariantService $variantService)
    {
        $this->stockService = $stockService;
        $this->variantService = $variantService;
    }

    public function index(): InertiaResponse
    {
        $this->authorize(PermissionsEnum::INVENTORY_VIEW, auth()->user());

        $variants = $this->stockService->listStockOverview(
            storeId: request()->integer('store_id') ?: null,
            categoryId: request()->integer('category_id') ?: null,
            brandId: request()->integer('brand_id') ?: null,
            lowStockOnly: request()->boolean('low_stock'),
            search: request()->string('search', '')->toString(),
            orderBy: request()->string('order_by', 'product_name')->toString(),
            orderDirection: request()->string('order_direction', 'asc')->toString(),
            perPage: request()->integer('per_page', 15),
            status: request()->string('status', 'active')->toString(),
        );

        return Inertia::render('Inventory/Index', [
            'variants' => new StockOverviewCollection($variants),
            'filters' => [
                'store_id' => request()->integer('store_id') ?: null,
                'category_id' => request()->integer('category_id') ?: null,
                'brand_id' => request()->integer('brand_id') ?: null,
                'low_stock' => request()->boolean('low_stock'),
                'search' => request()->string('search', '')->toString(),
                'order_by' => request()->string('order_by', 'product_name')->toString(),
                'order_direction' => request()->string('order_direction', 'asc')->toString(),
                'status' => request()->string('status', 'active')->toString(),
            ],
            'stores' => Store::query()->where('status', 'active')->get(['id', 'name', 'code']),
            'categories' => Category::query()->get(['id', 'name']),
            'brands' => Brand::query()->get(['id', 'name']),
        ]);
    }

    public function show(ShowInventoryRequest $request, ProductVariant $variant): InertiaResponse
    {
        $actor = $request->user() ?? abort(401);
        $canManageCatalog = $actor->can(PermissionsEnum::PRODUCTS_MANAGE->value);
        if (! $canManageCatalog) {
            $this->authorize(PermissionsEnum::INVENTORY_VIEW, $actor);
        }

        $variant->load([
            'values.option',
            'images',
            'saleUnits',
            'purchaseUnits',
        ]);

        $scope = app(ReportingScopeService::class);
        $storeIds = $scope->storeIds($actor, $request->integer('store_id') ?: null);
        $breakdown = $this->stockService->getVariantStockBreakdown($variant, $storeIds);
        $locationStoreIds = $scope->storeIds($actor);
        $locations = $variant->storeLocations()->whereIn('store_id', $locationStoreIds)->pluck('location_code', 'store_id');

        $product = $variant->product()->firstOrFail();
        $product->load(['brand', 'categories', 'measurementUnit', 'media']);
        $siblings = ProductVariant::query()
            ->where('product_id', $variant->product_id)
            ->with('values.option')
            ->orderBy('id')
            ->get();

        $priceReview = app(PriceReviewService::class);
        $pricing = $canManageCatalog ? $priceReview->summary($variant) : null;
        if ($pricing !== null && ! $actor->can(PermissionsEnum::CATALOG_VIEW->value)) {
            $pricing['offers'] = [];
            $pricing['catalog_id'] = null;
        }
        $canViewStockCost = $canManageCatalog || $actor->can(PermissionsEnum::DASHBOARD_PROFIT_VIEW->value);

        return Inertia::render('Inventory/Show/Index', [
            'initialTab' => $request->string('tab', 'overview')->value(),
            'locationStores' => Store::query()->whereIn('id', $locationStoreIds)->where('status', 'active')->orderBy('name')->get(['id', 'name', 'code'])
                ->map(fn (Store $store) => ['store_id' => $store->id, 'store_name' => $store->name, 'store_code' => $store->code, 'location_code' => $locations->get($store->id)]),
            'measurementUnits' => MeasurementUnit::query()->orderBy('name')->get(['id', 'name', 'abbreviation']),
            'product' => [
                'id' => $product->id,
                'name' => $product->name,
                'status' => $product->status,
                'brand' => $product->brand ? [
                    'id' => $product->brand->id,
                    'name' => $product->brand->name,
                ] : null,
                'categories' => $product->categories->map(fn (Category $category) => [
                    'id' => $category->id,
                    'name' => $category->name,
                ]),
                'measurement_unit' => $product->measurementUnit ? [
                    'id' => $product->measurementUnit->id,
                    'name' => $product->measurementUnit->name,
                    'abbreviation' => $product->measurementUnit->abbreviation,
                ] : null,
                'media' => $product->getMedia('images')->map(fn ($m) => [
                    'id' => $m->id,
                    'thumb_url' => $m->getUrl('thumb'),
                    'full_url' => $m->getUrl(),
                ]),
                'has_variants' => $product->options()->exists(),
            ],
            'variant' => [
                'pricing' => $pricing,
                'actual_costs' => $canViewStockCost ? $priceReview->actualCosts($variant, $storeIds) : null,
                'id' => $variant->id,
                'product_id' => $variant->product_id,
                'identifier' => $variant->identifier,
                'barcode' => $variant->barcode,
                'price' => (float) $variant->price,
                'purchase_price' => $canManageCatalog && $variant->purchase_price !== null ? (float) $variant->purchase_price : null,
                'margin_type' => $variant->margin_type->value,
                'margin_value' => $variant->margin_value !== null ? (float) $variant->margin_value : null,
                'stock' => (int) $breakdown['total_quantity'],
                'minimum_stock_level' => $variant->minimum_stock_level,
                'has_expiration' => $variant->has_expiration,
                'status' => $variant->status,
                'name' => $variant->name,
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
                'sale_units' => $variant->saleUnits->map(fn ($u) => [
                    'id' => $u->id,
                    'name' => $u->name,
                    'conversion_factor' => $u->conversion_factor,
                    'price' => (float) $u->price,
                    'status' => $u->status,
                    'sort_order' => $u->sort_order,
                    'type' => $u->type,
                ]),
                'purchase_units' => $variant->purchaseUnits->map(fn ($u) => [
                    'id' => $u->id,
                    'name' => $u->name,
                    'conversion_factor' => $u->conversion_factor,
                    'price' => $u->price,
                    'status' => $u->status,
                    'sort_order' => $u->sort_order,
                    'type' => $u->type,
                ]),
                'created_at' => $variant->created_at?->toISOString(),
                'updated_at' => $variant->updated_at?->toISOString(),
            ],
            'siblings' => $siblings->map(fn (ProductVariant $sibling) => [
                'id' => $sibling->id,
                'label' => $sibling->values->isNotEmpty()
                    ? $sibling->values->map(fn ($value) => $value->option?->name . ': ' . $value->value)->join(' / ')
                    : $product->name,
                'status' => $sibling->status,
            ]),
            'stores' => $breakdown['stores']->map(fn ($row) => [
                'store_id' => $row['store']?->id,
                'store_name' => $row['store']?->name,
                'store_code' => $row['store']?->code,
                'quantity' => $row['quantity'],
            ]),
        ]);
    }

    public function update(UpdateVariantDetailRequest $request, ProductVariant $variant): RedirectResponse
    {
        $this->authorize(PermissionsEnum::PRODUCTS_MANAGE);
        try {
            $this->variantService->update($variant, [
                ...$request->validated(),
                'replicate_pricing' => $request->boolean('replicate_pricing'),
                'replicate_inventory_policy' => $request->boolean('replicate_inventory_policy'),
            ]);
        } catch (InvalidArgumentException $exception) {
            return redirect()->back()->withErrors(['price' => $exception->getMessage()]);
        }

        return redirect()->back();
    }

    public function updateLocations(UpdateVariantLocationsRequest $request, ProductVariant $variant, VariantLocationService $service): RedirectResponse
    {
        $service->update($variant, $request->validated('locations'), $request->boolean('replicate_locations'));

        return redirect()->back();
    }
}
