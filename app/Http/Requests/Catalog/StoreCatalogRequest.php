<?php

declare(strict_types=1);

namespace App\Http\Requests\Catalog;

use App\Enums\PermissionsEnum;
use App\Http\Requests\Catalog\Concerns\ValidatesOfferPurchaseUnit;
use App\Models\Vendor;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

use function assert;

final class StoreCatalogRequest extends FormRequest
{
    use ValidatesOfferPurchaseUnit;

    public function authorize(): bool
    {
        return $this->user()?->can(PermissionsEnum::CATALOG_CREATE->value) ?? false;
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $vendor = $this->route('vendor');
        assert($vendor instanceof Vendor);

        return [
            'vendor_id' => [
                'bail',
                'required',
                'integer',
                Rule::in([$vendor->id]),
                Rule::unique('catalog')
                    ->where(
                        fn ($query) => $query
                            ->where('vendor_id', $this->input('vendor_id'))
                            ->where('product_variant_id', $this->input('product_variant_id'))
                            ->where('unit_id', $this->input('unit_id'))
                    ),
            ],
            'product_variant_id' => ['required', 'integer', 'exists:product_variants,id'],
            'unit_id' => ['nullable', 'integer', 'exists:product_variant_units,id'],
            'price' => ['required', 'numeric', 'min:0'],
            'payment_terms' => ['nullable', 'string', Rule::in(['immediate', 'credit', 'both'])],
            'details' => ['nullable', 'string', 'max:300'],
            'status' => ['required', 'in:active,inactive'],
            'minimum_order_quantity' => ['nullable', 'integer', 'min:0'],
            'lead_time_days' => ['nullable', 'integer', 'min:0'],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }

            $unitId = $this->input('unit_id');
            $this->validateOfferPurchaseUnit($validator, $this->integer('product_variant_id'), $unitId === null ? null : (int) $unitId);
        });
    }
}
