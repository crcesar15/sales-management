<?php

declare(strict_types=1);

namespace App\Http\Requests\SalesOrders;

use App\Models\SalesOrder;
use App\Services\SaleAccessService;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class CancelSalesOrderRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        $actor = $this->user();
        $order = $this->route('salesOrder');

        return $actor !== null && $order instanceof SalesOrder
            && app(SaleAccessService::class)->canAttemptCancellation($actor, $order);
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        $amount = ['required_with:refund', 'string', 'regex:/\A[0-9]{1,10}(?:\.[0-9]{1,6})?\z/'];

        return [
            'reason' => ['required', 'string', 'max:1000'],
            'refund' => ['sometimes', 'required', 'array:operation_id,cash_amount,qr_amount,confirmed,cash_register_shift_id'],
            'refund.operation_id' => ['required_with:refund', 'string', 'uuid'],
            'refund.cash_amount' => $amount,
            'refund.qr_amount' => $amount,
            'refund.confirmed' => [Rule::when($this->has('refund'), ['required', 'boolean:strict', 'accepted'])],
            'refund.cash_register_shift_id' => ['nullable', 'integer', 'min:1'],
        ];
    }
}
