<?php

declare(strict_types=1);

namespace App\Http\Requests\Api\Vendors;

use App\Enums\PermissionsEnum;
use App\Http\Requests\Catalog\Concerns\ValidatesOfferPurchaseUnit;
use App\Models\ProductVariant;
use App\Models\Vendor;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

use function assert;

final class SaveVendorCatalogRequest extends FormRequest
{
    use ValidatesOfferPurchaseUnit;

    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return $this->user()?->canAny([
            PermissionsEnum::CATALOG_CREATE->value,
            PermissionsEnum::CATALOG_EDIT->value,
        ]) ?? false;
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $vendor = $this->route('vendor');
        $variant = $this->route('variant');
        assert($vendor instanceof Vendor);
        assert($variant === null || $variant instanceof ProductVariant);

        $prefix = $variant === null ? 'variants.*.' : 'record.';
        $identityRules = $variant === null
            ? [
                'variants' => ['present', 'array', 'max:100'],
                'variants.*' => ['array'],
                'variants.*.id' => ['required', 'integer', 'distinct', 'exists:product_variants,id'],
            ]
            : [
                'record' => ['present', 'array'],
                'record.id' => ['sometimes', 'integer', Rule::in([$variant->id])],
                'record.previous_product_id' => ['nullable', 'integer', 'exists:product_variants,id'],
            ];

        return [
            ...$identityRules,
            $prefix . 'vendor_id' => ['sometimes', 'integer', Rule::in([$vendor->id])],
            $prefix . 'product_variant_id' => ['sometimes', 'integer'],
            $prefix . 'price' => ['required', 'numeric', 'min:0'],
            $prefix . 'unit_id' => ['nullable', 'integer', 'exists:product_variant_units,id'],
            $prefix . 'payment_terms' => ['nullable', 'in:immediate,credit,both'],
            $prefix . 'details' => ['nullable', 'string', 'max:300'],
            $prefix . 'status' => ['sometimes', 'in:active,inactive'],
            $prefix . 'minimum_order_quantity' => ['nullable', 'integer', 'min:0'],
            $prefix . 'lead_time_days' => ['nullable', 'integer', 'min:0'],
            $prefix . 'is_outdated' => ['sometimes', 'boolean'],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }

            $variant = $this->route('variant');
            assert($variant === null || $variant instanceof ProductVariant);

            $records = $variant === null ? $this->array('variants') : [$this->array('record')];
            foreach ($records as $index => $record) {
                $variantId = $variant === null ? (int) $record['id'] : $variant->id;
                if (isset($record['product_variant_id']) && (int) $record['product_variant_id'] !== $variantId) {
                    $path = $variant === null ? "variants.$index.product_variant_id" : 'record.product_variant_id';
                    $validator->errors()->add($path, 'Select the same product variant as the offer.');
                }

                $unitId = isset($record['unit_id']) ? (int) $record['unit_id'] : null;
                $this->validateOfferPurchaseUnit($validator, $variantId, $unitId);
            }
        });
    }
}
