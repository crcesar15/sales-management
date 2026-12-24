<?php

declare(strict_types=1);

namespace App\Services;

use App\Enums\CashRegisterShiftStatus;
use App\Enums\PermissionsEnum;
use App\Enums\RolesEnum;
use App\Enums\SalesOrderPaymentStatus;
use App\Enums\SalesOrderStatus;
use App\Models\SalesOrder;
use App\Models\Store;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;

/** Sale authority for actors checked by the account access middleware. */
final class SaleAccessService
{
    public function __construct(private readonly ReportingScopeService $history) {}

    /** @return Builder<Store> */
    public function activeStores(User $actor, bool $pos = false): Builder
    {
        return Store::query()->where('status', 'active')
            ->when($pos || ! $actor->hasRole(RolesEnum::ADMIN->value), fn ($stores) => $stores
                ->whereHas('users', fn ($users) => $users->whereKey($actor->id)));
    }

    public function canCreate(User $actor, int $storeId): bool
    {
        return $actor->can(PermissionsEnum::SALES_CREATE->value)
            && $this->activeStores($actor)->whereKey($storeId)->exists();
    }

    public function canView(User $actor, SalesOrder $order): bool
    {
        return $actor->can(PermissionsEnum::SALES_VIEW->value)
            && $this->history->sales($actor)->whereKey($order->id)->exists();
    }

    public function canManage(User $actor, SalesOrder $order, bool $deliveredCollection = false): bool
    {
        if (! $actor->can(PermissionsEnum::SALES_MANAGE->value) || ! $this->canView($actor, $order)) {
            return false;
        }

        if ($deliveredCollection && in_array($order->status, [SalesOrderStatus::FULFILLED, SalesOrderStatus::COMPLETED], true)) {
            return true;
        }

        // Preserve the explicit shift binding of a draft without assigning it an origin.
        $shiftBoundDraft = $order->status === SalesOrderStatus::DRAFT && $order->cash_register_shift_id !== null;
        if (! $this->activeStores($actor, pos: $shiftBoundDraft)->whereKey($order->store_id)->exists()) {
            return false;
        }

        if (! $shiftBoundDraft) {
            return true;
        }

        return $order->user_id === $actor->id
            && $order->payment_status === SalesOrderPaymentStatus::PENDING
            && $order->cashRegisterShift()->where('user_id', $actor->id)
                ->where('status', CashRegisterShiftStatus::OPEN)
                ->whereHas('register', fn ($register) => $register->where('store_id', $order->store_id))
                ->exists();
    }
}
