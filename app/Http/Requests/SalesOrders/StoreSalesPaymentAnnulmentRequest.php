<?php

declare(strict_types=1);

namespace App\Http\Requests\SalesOrders;

use App\Enums\PermissionsEnum;
use App\Models\SalesOrder;
use App\Models\User;
use App\Services\ReceiptReassignmentService;
use App\Services\SaleAccessService;
use Illuminate\Foundation\Http\FormRequest;

final class StoreSalesPaymentAnnulmentRequest extends FormRequest
{
    public function authorize(SaleAccessService $access): bool
    {
        $actor = $this->user();
        $sale = $this->route('salesOrder');

        return $actor instanceof User && $sale instanceof SalesOrder && ReceiptReassignmentService::authorized($actor)
            && $actor->can(PermissionsEnum::SHIFTS_VIEW->value) && $access->canView($actor, $sale);
    }

    protected function prepareForValidation(): void
    {
        $reason = $this->input('reason');
        if (is_string($reason)) {
            $this->merge(['reason' => mb_trim($reason)]);
        }
    }

    /** @return array<string, list<string>> */
    public function rules(): array
    {
        return [
            'operation_id' => ['required', 'uuid'],
            'expected_version' => ['required', 'integer', 'min:0'],
            'mode' => ['required', 'in:open,historical'],
            'reason' => ['required', 'string', 'max:2000'],
        ];
    }
}
