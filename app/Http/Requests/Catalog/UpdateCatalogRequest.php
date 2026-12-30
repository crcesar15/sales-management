<?php

declare(strict_types=1);

namespace App\Http\Requests\Catalog;

use App\Enums\PermissionsEnum;
use App\Http\Requests\Catalog\Concerns\ValidatesOfferPurchaseUnit;
use App\Models\Catalog;
use App\Models\Vendor;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

use function assert;

final class UpdateCatalogRequest extends FormRequest
{
    use ValidatesOfferPurchaseUnit;

    public function authorize(): bool
    {
        if (! $this->user()?->can(PermissionsEnum::CATALOG_EDIT->value)) {
            return false;
        }

        $vendor = $this->route('vendor');
        $catalog = $this->route('catalog');
        abort_unless($vendor instanceof Vendor && $catalog instanceof Catalog && $catalog->vendor_id === $vendor->id, 404);

        return true;
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $vendor = $this->route('vendor');
        $catalog = $this->route('catalog');
        assert($vendor instanceof Vendor);
        assert($catalog instanceof Catalog);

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
                            ->where('unit_id', $this->input('unit_id', $catalog->unit_id))
                    )
                    ->ignore($catalog->id),
            ],
            'product_variant_id' => ['required', 'integer', 'exists:product_variants,id'],
            'unit_id' => ['nullable', 'integer', 'exists:product_variant_units,id'],
            'price' => ['required', 'numeric', 'min:0'],
            'is_outdated' => ['sometimes', 'boolean'],
            'confirm_price' => ['sometimes', 'boolean'],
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

            $catalog = $this->route('catalog');
            assert($catalog instanceof Catalog);

            $unitId = $this->input('unit_id', $catalog->unit_id);
            $this->validateOfferPurchaseUnit($validator, $this->integer('product_variant_id'), $unitId === null ? null : (int) $unitId);
        });
    }
}
