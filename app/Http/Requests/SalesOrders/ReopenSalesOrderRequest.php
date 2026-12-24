<?php

declare(strict_types=1);

namespace App\Http\Requests\SalesOrders;

use App\Models\SalesOrder;
use App\Services\SaleAccessService;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

final class ReopenSalesOrderRequest extends FormRequest
{
    public function authorize(): bool
    {
        $actor = $this->user();
        $order = $this->route('salesOrder');

        return $actor !== null && $order instanceof SalesOrder
            && app(SaleAccessService::class)->canManage($actor, $order);
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [];
    }
}
