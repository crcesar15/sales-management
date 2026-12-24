<?php

declare(strict_types=1);

namespace App\Http\Requests\Api\SalesOrders;

use Illuminate\Foundation\Http\FormRequest;

final class CustomerDebtWarningRequest extends FormRequest
{
    /** @return array<string, list<string>> */
    public function rules(): array
    {
        return [
            'channel' => ['required', 'string', 'in:administration,pos'],
            'customer_id' => ['required', 'integer', 'min:1'],
            'store_id' => ['exclude_unless:channel,administration', 'required', 'integer', 'min:1'],
            'sales_order_id' => ['exclude_unless:channel,administration', 'sometimes', 'required', 'integer', 'min:1'],
        ];
    }
}
