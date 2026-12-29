<?php

declare(strict_types=1);

namespace App\Http\Requests\SalesOrders;

use App\Enums\PermissionsEnum;
use App\Models\SalesOrder;
use App\Models\User;
use App\Services\ReceiptReassignmentService;
use App\Services\SaleAccessService;
use Illuminate\Foundation\Http\FormRequest;

final class StoreSalesPaymentReplacementRequest extends FormRequest
{
    public function authorize(SaleAccessService $access): bool
    {
        $actor = $this->user();
        $sale = $this->route('salesOrder');

        return $actor instanceof User && $sale instanceof SalesOrder && ReceiptReassignmentService::authorized($actor)
            && $actor->can(PermissionsEnum::SHIFTS_VIEW->value) && $access->canView($actor, $sale);
    }

    /** @return array<string, list<string>> */
    public function rules(): array
    {
        return [
            'operation_id' => ['required', 'uuid'],
            'expected_version' => ['required', 'integer', 'min:0', 'max:4294967294'],
            'mode' => ['required', 'in:open,historical'],
            'reason' => ['required', 'string', 'max:2000'],
            'evidence' => ['required', 'string', 'max:2000'],
            'received_amount' => ['bail', 'required', 'string', 'regex:/\\A[0-9]{1,10}(?:\\.[0-9]{1,6})?\\z/', 'numeric', 'gt:0'],
            'payment_method' => ['prohibited'],
        ];
    }

    protected function prepareForValidation(): void
    {
        foreach (['reason', 'evidence'] as $field) {
            $value = $this->input($field);
            if (is_string($value)) {
                $this->merge([$field => mb_trim($value)]);
            }
        }
    }
}
