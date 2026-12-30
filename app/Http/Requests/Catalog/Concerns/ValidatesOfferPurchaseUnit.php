<?php

declare(strict_types=1);

namespace App\Http\Requests\Catalog\Concerns;

use App\Models\ProductVariantUnit;
use Illuminate\Validation\Validator;

trait ValidatesOfferPurchaseUnit
{
    protected function validateOfferPurchaseUnit(Validator $validator, int $variantId, ?int $unitId): void
    {
        if ($unitId !== null && ! ProductVariantUnit::query()->whereKey($unitId)
            ->where('product_variant_id', $variantId)->where('type', 'purchase')->where('status', 'active')->exists()
        ) {
            $validator->errors()->add('unit_id', 'Select a valid purchase unit for this product.');
        }
    }
}
