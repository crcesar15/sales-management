<?php

declare(strict_types=1);

namespace App\Http\Requests\SalesOrders;

use App\Models\SalesOrder;
use App\Services\ReceiptReassignmentService;
use App\Services\SaleAccessService;
use Illuminate\Foundation\Http\FormRequest;

final class ReassignReceiptRequest extends FormRequest
{
    public function authorize(): bool
    {
        $actor = $this->user();

        $source = $this->route('salesOrder');
        if ($actor === null || ! ReceiptReassignmentService::authorized($actor) || ! $source instanceof SalesOrder) {
            return false;
        }

        $access = app(SaleAccessService::class);
        if (! $access->canView($actor, $source)) {
            return false;
        }

        $targetId = filter_var($this->input('target_sales_order_id'), FILTER_VALIDATE_INT);
        if ($targetId === false || $targetId < 1) {
            return true; // Leave malformed IDs to the existing validation rules.
        }

        $target = SalesOrder::query()->find($targetId);

        return $target !== null && $access->canView($actor, $target);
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
