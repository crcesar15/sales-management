<?php

declare(strict_types=1);

namespace App\Http\Requests\SalesOrders;

use App\Models\SalesOrder;
use App\Services\SaleAccessService;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\In;

final class ExceptionalCancelSalesOrderRequest extends FormRequest
{
    public function authorize(): bool
    {
        $actor = $this->user();
        $order = $this->route('salesOrder');

        return $actor !== null && $order instanceof SalesOrder
            && app(SaleAccessService::class)->canAttemptExceptionalPosCancellation($actor, $order, $order->cashRegisterShift);
    }

    /** @return array<string, list<string|In>> */
    public function rules(): array
    {
        return [
            'cashier_status' => ['required', 'string', Rule::in(['ausente', 'bloqueado'])],
            'reason' => ['required', 'string', 'max:1000'],
        ];
    }
}
