<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Enums\PermissionsEnum;
use App\Http\Requests\Products\ListProductsRequest;
use App\Http\Requests\Products\StoreProductRequest;
use App\Http\Requests\Products\UpdateProductRequest;
use App\Http\Resources\Product\ProductCollection;
use App\Models\Brand;
use App\Models\Category;
use App\Models\MeasurementUnit;
use App\Models\Product;
use App\Models\ProductOption;
use App\Models\ProductOptionValue;
use App\Models\ProductVariant;
use App\Services\ProductService;
use App\Services\ProductVariantService;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response as InertiaResponse;
use InvalidArgumentException;

final class ProductController extends Controller
{
    private readonly ProductService $productService;

    public function __construct(ProductService $productService)
    {
        $this->productService = $productService;
    }

    public function index(ListProductsRequest $request): InertiaResponse
    {
        $this->authorize(PermissionsEnum::PRODUCTS_VIEW);

        $filters = $request->validated();

        $products = $this->productService->list(
            status: $filters['status'],
            filter: $filters['filter'],
            brandId: $filters['brand_id'],
            categoryId: $filters['category_id'],
            orderBy: $filters['order_by'],
            orderDirection: $filters['order_direction'],
            perPage: $filters['per_page'],
        );

        return Inertia::render('Products/Index', [
            'products' => new ProductCollection($products),
            'filters' => $filters,
        ]);
    }

    public function create(): InertiaResponse
    {
        $this->authorize(PermissionsEnum::PRODUCTS_CREATE);

        return Inertia::render('Products/Create/Index', [
            'brands' => Brand::orderBy('name')->get(),
            'categories' => Category::orderBy('name')->get(),
            'measurementUnits' => MeasurementUnit::orderBy('name')->get(),
        ]);
    }

    public function store(StoreProductRequest $request): RedirectResponse
    {
        $this->authorize(PermissionsEnum::PRODUCTS_CREATE);
        $data = $request->validated();
        $product = $this->productService->create($data);

        $destinationPermission = $product->variants->count() > 1
            ? PermissionsEnum::PRODUCTS_EDIT
            : PermissionsEnum::INVENTORY_VIEW;

        if ($request->user()?->can($destinationPermission->value) !== true) {
            Inertia::flash('catalogConfigurableProductSaved', true);

            return redirect()->route('products.create');
        }

        if ($product->variants->count() > 1) {
            return redirect()->route('products.edit', $product);
        }

        return redirect()->route('inventory.variants.show', $product->variants->first());
    }

    public function edit(Product $product, ProductVariantService $variantService): InertiaResponse
    {
        $this->authorize(PermissionsEnum::PRODUCTS_EDIT);

        $product->load([
            'brand',
            'categories',
            'measurementUnit',
            'media',
            'variants' => fn ($q) => $q
                ->with('values.option'),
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

        return Inertia::render('Products/Edit/Index', [
            'baseUnitChangeNeedsConversionReview' => $this->productService->baseUnitChangeNeedsConversionReview($product),
            'canAddProductOption' => $variantService->canAddProductOption($product),
            'product' => [
                ...$product->toArray(),
                'brand_id' => $product->brand_id,
                'measurement_unit_id' => $product->measurement_unit_id,
                'categories' => $categories,
                'media' => $media,
                'variants' => $variants,
                'options' => $options,
                'has_variants' => $product->options()->exists(),
            ],
            'brands' => Brand::orderBy('name')->get(),
            'categories' => Category::orderBy('name')->get(),
            'measurementUnits' => MeasurementUnit::orderBy('name')->get(),
        ]);
    }

    public function update(UpdateProductRequest $request, Product $product): RedirectResponse
    {
        $this->authorize(PermissionsEnum::PRODUCTS_EDIT);
        $this->productService->update($product, $request->validated());

        return redirect()->back();
    }

    public function destroy(Product $product): RedirectResponse
    {
        $this->authorize(PermissionsEnum::PRODUCTS_DELETE);

        try {
            $this->productService->delete($product);
        } catch (InvalidArgumentException $e) {
            return redirect()->back()->withErrors($e->getMessage());
        }

        return redirect()->route('products');
    }

    public function restore(int $id): RedirectResponse
    {
        $this->authorize(PermissionsEnum::PRODUCTS_RESTORE);

        $this->productService->restore($id);

        return redirect()->route('products');
    }
}
