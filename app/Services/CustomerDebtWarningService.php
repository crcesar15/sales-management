<?php

declare(strict_types=1);

namespace App\Services;

use App\Enums\SalesOrderStatus;
use App\Models\Customer;
use App\Models\SalesOrder;
use App\Models\User;
use Brick\Math\BigDecimal;
use Illuminate\Support\Facades\DB;

final class CustomerDebtWarningService
{
    public function __construct(private readonly SaleAccessService $saleAccess) {}

    public function outstandingBalance(User $actor, int $customerId, ?int $sellingStoreId, ?int $salesOrderId): string
    {
        if ($salesOrderId !== null) {
            $draft = SalesOrder::query()
                ->where('status', SalesOrderStatus::DRAFT)
                ->where('store_id', $sellingStoreId)
                ->find($salesOrderId);
            abort_unless($draft !== null && $this->saleAccess->canEdit($actor, $draft), 403);
        } else {
            abort_unless($sellingStoreId === null
                ? $this->saleAccess->canReceiveInShift($actor, $this->saleAccess->ownReceivingShift($actor), pos: true)
                : $this->saleAccess->canCreate($actor, $sellingStoreId), 403);
        }

        // The selling context is scoped; only the amount deliberately spans every store.
        return DB::transaction(function () use ($customerId): string {
            $customer = Customer::query()->where('status', 'active')->findOrFail($customerId, ['id']);

            return $customer->salesOrders()
                ->whereNotNull('fulfilled_at')
                ->whereIn('status', [SalesOrderStatus::FULFILLED, SalesOrderStatus::COMPLETED])
                ->with(['payments.reassignment', 'incomingReceiptReassignments.receipt'])
                ->select(['id', 'status', 'total'])
                ->lazyById()
                ->reduce(
                    fn (BigDecimal $total, SalesOrder $order): BigDecimal => $total->plus($order->exactOutstandingBalance()),
                    BigDecimal::of('0.00'),
                )->toString();
        });
    }
}
