<?php

declare(strict_types=1);

namespace App\Http\Requests\SalesOrders;

use App\Enums\PermissionsEnum;
use App\Http\Requests\SalesOrders\Concerns\NormalizesSaleAmounts;
use App\Services\SaleAccessService;
use App\Services\SalesOrderTotalsService;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

final class StoreSalesOrderRequest extends FormRequest
{
    use NormalizesSaleAmounts;

    public function authorize(): bool
    {
        $actor = $this->user();
        $storeId = filter_var($this->input('store_id'), FILTER_VALIDATE_INT);

        return $actor !== null && $actor->can(PermissionsEnum::SALES_CREATE->value)
            && ($storeId === false || app(SaleAccessService::class)->canCreate($actor, $storeId));
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'store_id' => ['required', 'integer', 'min:1'],
            'discount_type' => ['sometimes', 'required', 'string', 'in:flat,percentage'],
            'discount_value' => ['sometimes', 'required', 'numeric', 'min:0', 'decimal:0,6', 'max:' . SalesOrderTotalsService::MAX_DISCOUNT_VALUE],
            'items' => ['required', 'array', 'min:1'],
            'items.*.product_variant_id' => ['required', 'integer', 'exists:product_variants,id'],
            'items.*.sale_unit_id' => ['nullable', 'integer', 'exists:product_variant_units,id'],
            'items.*.quantity' => ['required', 'integer', 'min:1'],
            'items.*.unit_price' => ['required', 'numeric', 'min:0', 'decimal:0,6', 'max:' . SalesOrderTotalsService::MAX_AMOUNT],
            'items.*.line_discount' => ['sometimes', 'required', 'numeric', 'min:0', 'decimal:0,6', 'max:' . SalesOrderTotalsService::MAX_AMOUNT],
        ];
    }
}
