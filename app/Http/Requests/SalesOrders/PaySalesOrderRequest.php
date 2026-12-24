<?php

declare(strict_types=1);

namespace App\Http\Requests\SalesOrders;

use App\Models\SalesOrder;
use App\Services\SaleAccessService;
use Illuminate\Foundation\Http\FormRequest;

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
            && app(SaleAccessService::class)->canManage($actor, $order, deliveredCollection: true);
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, array<int, string>>
     */
    public function rules(): array
    {
        return [
            'payments' => ['required', 'array', 'min:1'],
            'payments.*.payment_method' => ['required', 'string', 'in:cash,credit_card,qr,transfer'],
            'payments.*.amount' => ['required', 'numeric', 'min:0.000001'],
            'payments.*.reference' => ['nullable', 'string', 'max:255'],
        ];
    }
}
