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
use App\Services\ProductService;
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

    public function edit(Product $product): InertiaResponse
    {
        $this->authorize(PermissionsEnum::PRODUCTS_EDIT);

        return Inertia::render('Products/Edit/Index', $this->productService->editProps($product));
    }

    public function update(UpdateProductRequest $request, Product $product): RedirectResponse
    {
        $this->authorize(PermissionsEnum::PRODUCTS_EDIT);
        $data = $request->validated();
        $this->productService->update($product, $data);

        if (! empty($data['pending_variants'])) {
            return redirect()->route('products.edit', $product);
        }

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
