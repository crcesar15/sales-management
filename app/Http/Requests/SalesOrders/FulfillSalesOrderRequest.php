<?php

declare(strict_types=1);

namespace App\Http\Requests\SalesOrders;

use App\Models\SalesOrder;
use App\Services\SaleAccessService;
use Illuminate\Foundation\Http\FormRequest;

final class FulfillSalesOrderRequest extends FormRequest
{
    public function authorize(): bool
    {
        $actor = $this->user();
        $order = $this->route('salesOrder');

        return $actor !== null && $order instanceof SalesOrder
            && app(SaleAccessService::class)->canManage($actor, $order);
    }

    /** @return array<string, array<int, string>> */
    public function rules(): array
    {
        return [
            'handover_token' => ['required', 'uuid'],
        ];
    }
}
