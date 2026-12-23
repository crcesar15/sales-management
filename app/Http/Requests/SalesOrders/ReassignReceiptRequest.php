<?php

declare(strict_types=1);

namespace App\Http\Requests\SalesOrders;

use App\Services\ReceiptReassignmentService;
use Illuminate\Foundation\Http\FormRequest;

final class ReassignReceiptRequest extends FormRequest
{
    public function authorize(): bool
    {
        $actor = $this->user();

        return $actor !== null && ReceiptReassignmentService::authorized($actor);
    }

    /** @return array<string, list<string>> */
    public function rules(): array
    {
        return [
            'target_sales_order_id' => ['required', 'integer', 'min:1'],
            'reason' => ['required', 'string', 'max:1000'],
        ];
    }
}
