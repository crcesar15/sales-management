<?php

declare(strict_types=1);

namespace App\Http\Requests\Api\SalesOrders;

use App\Enums\PermissionsEnum;
use App\Enums\SalesOrderStatus;
use App\Models\SalesOrder;
use App\Services\SaleAccessService;
use Illuminate\Foundation\Http\FormRequest;

final class SearchSaleVariantsRequest extends FormRequest
{
    public function authorize(): bool
    {
        $actor = $this->user();

        return $actor !== null && ($this->exists('sales_order_id')
            ? $actor->can([PermissionsEnum::SALES_VIEW->value, PermissionsEnum::SALES_MANAGE->value])
            : $actor->can(PermissionsEnum::SALES_CREATE->value));
    }

    /** @return array<string, list<string>> */
    public function rules(): array
    {
        return [
            'store_id' => ['required_without:sales_order_id', 'filled', 'integer', 'min:1'],
            'sales_order_id' => ['sometimes', 'required', 'integer', 'min:1'],
            'filter' => ['nullable', 'string', 'max:255'],
            'includes' => ['nullable', 'string', 'max:255'],
        ];
    }

    public function authorizedStore(SaleAccessService $access): int
    {
        $actor = $this->user() ?? abort(401);
        $storeId = $this->integer('store_id');
        if ($this->exists('sales_order_id')) {
            $order = SalesOrder::query()->find($this->integer('sales_order_id'));
            abort_unless($order !== null && $access->canManage($actor, $order) && $order->status === SalesOrderStatus::DRAFT, 403);
            abort_if($this->exists('store_id') && $storeId !== $order->store_id, 403);

            return $order->store_id;
        }

        abort_unless($access->canCreate($actor, $storeId), 403);

        return $storeId;
    }
}
