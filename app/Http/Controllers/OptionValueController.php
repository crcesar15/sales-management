<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Enums\PermissionsEnum;
use App\Http\Requests\Products\DestroyOptionValueRequest;
use App\Http\Requests\Products\StoreOptionValueRequest;
use App\Models\Product;
use App\Models\ProductOption;
use App\Models\ProductOptionValue;
use App\Services\ProductVariantService;
use Illuminate\Http\RedirectResponse;
use InvalidArgumentException;

final class OptionValueController extends Controller
{
    private ProductVariantService $variantService;

    public function __construct(ProductVariantService $variantService)
    {
        $this->variantService = $variantService;
    }

    public function store(StoreOptionValueRequest $request, Product $product, ProductOption $option): RedirectResponse
    {
        $this->authorize(PermissionsEnum::PRODUCTS_MANAGE);

        $this->variantService->storeOptionValue($option, $request->validated()['value']);

        return redirect()->route('products.edit', $product);
    }

    public function destroy(DestroyOptionValueRequest $request, Product $product, ProductOption $option, ProductOptionValue $value): RedirectResponse
    {
        $this->authorize(PermissionsEnum::PRODUCTS_MANAGE);

        try {
            $this->variantService->destroyOptionValue($product, $option, $value, (bool) ($request->validated()['require_remaining_value'] ?? false));
        } catch (InvalidArgumentException $e) {
            return redirect()->back()->withErrors(['optionValueRemoval' => $e->getMessage()]);
        }

        return redirect()->route('products.edit', $product);
    }
}
