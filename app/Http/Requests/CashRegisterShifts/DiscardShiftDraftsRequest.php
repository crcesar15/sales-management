<?php

declare(strict_types=1);

namespace App\Http\Requests\CashRegisterShifts;

use App\Models\CashRegisterShift;
use App\Services\SalesOrderService;
use Illuminate\Foundation\Http\FormRequest;

final class DiscardShiftDraftsRequest extends FormRequest
{
    public function authorize(SalesOrderService $salesOrders): bool
    {
        $actor = $this->user();
        $shift = $this->route('shift');

        return $actor !== null && $shift instanceof CashRegisterShift
            && $salesOrders->canDiscardClosingDrafts($shift, $actor);
    }

    /** @return array<string, list<string>> */
    public function rules(): array
    {
        $shift = $this->route('shift');
        $own = $shift instanceof CashRegisterShift && $shift->user_id === $this->user()?->id;

        return [
            'sale_ids' => ['required', 'array', 'list', 'min:1'],
            'sale_ids.*' => ['required', 'integer:strict', 'min:1', 'distinct:strict'],
            'reason' => [$own ? 'nullable' : 'required', 'string', 'max:1000'],
        ];
    }

    /** @return list<int> */
    public function saleIds(): array
    {
        /** @var list<int> $ids */
        $ids = $this->validated('sale_ids');

        return $ids;
    }
}
