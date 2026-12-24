<?php

declare(strict_types=1);

namespace App\Http\Requests\SalesOrders;

use App\Enums\SalesOrderStatus;
use App\Http\Requests\SalesOrders\Concerns\NormalizesSaleAmounts;
use App\Models\SalesOrder;
use App\Services\SaleAccessService;
use App\Services\SalesOrderTotalsService;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

final class UpdateSalesOrderRequest extends FormRequest
{
    use NormalizesSaleAmounts;

    public function authorize(): bool
    {
        $actor = $this->user();
        $order = $this->route('salesOrder');

        return $actor !== null && $order instanceof SalesOrder
            && app(SaleAccessService::class)->canManage($actor, $order);
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'customer_id' => ['nullable', 'integer', 'exists:customers,id'],
            'is_walk_in' => ['required', 'boolean'],
            'discount_type' => ['required', 'string', 'in:flat,percentage'],
            'discount_value' => ['required', 'numeric', 'min:0', 'decimal:0,6', 'max:' . SalesOrderTotalsService::MAX_DISCOUNT_VALUE],
            'notes' => ['nullable', 'string', 'max:1000'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.product_variant_id' => ['required', 'integer', 'exists:product_variants,id'],
            'items.*.sale_unit_id' => ['nullable', 'integer', 'exists:product_variant_units,id'],
            'items.*.quantity' => ['required', 'integer', 'min:1'],
            'items.*.unit_price' => ['required', 'numeric', 'min:0', 'decimal:0,6', 'max:' . SalesOrderTotalsService::MAX_AMOUNT],
            'items.*.line_discount' => ['sometimes', 'required', 'numeric', 'min:0', 'decimal:0,6', 'max:' . SalesOrderTotalsService::MAX_AMOUNT],
        ];
    }

    /**
     * @param  \Illuminate\Validation\Validator  $validator
     */
    public function withValidator($validator): void
    {
        $validator->after(function ($validator): void {
            /** @var SalesOrder|null $salesOrder */
            $salesOrder = $this->route('salesOrder');

            if ($salesOrder === null) {
                return;
            }

            if ($this->input('customer_id') === null && ! $this->boolean('is_walk_in')) {
                $validator->errors()->add(
                    'customer_id',
                    __('Select a customer or mark the sale as walk-in')
                );
            }

            if ($salesOrder->status !== SalesOrderStatus::DRAFT) {
                $validator->errors()->add(
                    'status',
                    'Only draft orders can be updated.'
                );
            }
        });
    }
}
