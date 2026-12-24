<?php

declare(strict_types=1);

namespace App\Http\Requests\SalesOrders;

use App\Models\SalesOrder;
use App\Models\SalesOrderPayment;
use App\Services\SaleAccessService;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\In;

final class PaySalesOrderRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        $actor = $this->user();
        $order = $this->route('salesOrder');

        return $actor !== null && $order instanceof SalesOrder
            && app(SaleAccessService::class)->canCollect($actor, $order);
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, array<int, In|string>>
     */
    public function rules(): array
    {
        return [
            'payments' => ['required', 'array', 'min:1'],
            'payments.*.payment_method' => ['required', 'string', Rule::in(SalesOrderPayment::COLLECTION_METHODS)],
            'payments.*.amount' => ['required', 'numeric', 'min:0.000001'],
            'payments.*.reference' => ['nullable', 'string', 'max:255'],
        ];
    }
}
