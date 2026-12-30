<?php

declare(strict_types=1);

namespace App\Services;

use App\Enums\CashRegisterShiftStatus;
use App\Enums\CashRegisterStatus;
use App\Enums\PermissionsEnum;
use App\Enums\RolesEnum;
use App\Enums\SalesOrderOrigin;
use App\Enums\SalesOrderPaymentStatus;
use App\Enums\SalesOrderStatus;
use App\Models\CashRegisterShift;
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

    public function canManage(User $actor, SalesOrder $order): bool
    {
        return $order->origin === SalesOrderOrigin::ADMINISTRATION
            && $this->hasManagementAccess($actor, $order)
            && $this->activeStores($actor)->whereKey($order->store_id)->exists();
    }

    public function canAttemptCancellation(User $actor, SalesOrder $order): bool
    {
        // Let an otherwise authorized historical delivery reach the existing business rejection, not a write.
        return $this->canManage($actor, $order)
            || ($order->origin === null && $this->isProvenDelivered($order)
                && $this->hasManagementAccess($actor, $order)
                && $this->activeStores($actor)->whereKey($order->store_id)->exists());
    }

    public function canAttemptExceptionalPosCancellation(User $actor, SalesOrder $order, ?CashRegisterShift $shift): bool
    {
        if ($shift === null || $order->origin !== SalesOrderOrigin::POS
            || $order->cash_register_shift_id !== $shift->id || $order->user_id !== $shift->user_id
            || $actor->id === $shift->user_id || $order->store_id !== $shift->register?->store_id) {
            return false;
        }

        $grants = $actor->getAllPermissions()->where('guard_name', 'web')->pluck('name');

        return $grants->contains(PermissionsEnum::SALES_VIEW->value)
            && $grants->contains(PermissionsEnum::SALES_VIEW_ALL->value)
            && $this->activeStores($actor)->whereKey($order->store_id)->exists()
            && app(ShiftAccessService::class)->canClose($actor, $shift, exceptional: true);
    }

    public function canEdit(User $actor, SalesOrder $order): bool
    {
        if ($order->origin !== SalesOrderOrigin::POS) {
            return $this->canManage($actor, $order);
        }

        if ($order->user_id !== $actor->id
            || ! $this->hasManagementAccess($actor, $order)
            || ! $this->activeStores($actor, pos: true)->whereKey($order->store_id)->exists()) {
            return false;
        }

        return $this->canResumePos($actor, $order, app(ShiftAccessService::class)->findOwnOpenShift($actor));
    }

    public function canResumePos(User $actor, SalesOrder $order, ?CashRegisterShift $shift): bool
    {
        return $shift !== null
            && $shift->status === CashRegisterShiftStatus::OPEN
            && $shift->user_id === $actor->id
            && $order->origin === SalesOrderOrigin::POS
            && $order->status === SalesOrderStatus::DRAFT
            && $order->payment_status === SalesOrderPaymentStatus::PENDING
            && $order->fulfilled_at === null
            && $order->user_id === $actor->id
            && $order->cash_register_shift_id === $shift->id
            && $order->store_id === $shift->register?->store_id;
    }

    public function canCollect(User $actor, SalesOrder $order): bool
    {
        if ($this->isProvenDelivered($order)) {
            return $this->hasManagementAccess($actor, $order);
        }

        return $this->canManage($actor, $order);
    }

    public function ownReceivingShift(User $actor, bool $lock = false): ?CashRegisterShift
    {
        return CashRegisterShift::query()
            ->with('register')
            ->where('user_id', $actor->id)
            ->where('status', CashRegisterShiftStatus::OPEN)
            ->latest('opened_at')
            ->when($lock, fn (Builder $query) => $query->lockForUpdate())
            ->first();
    }

    public function canReceiveInShift(User $actor, ?CashRegisterShift $shift, bool $pos = false): bool
    {
        return $shift !== null
            && $shift->user_id === $actor->id
            && $shift->status === CashRegisterShiftStatus::OPEN
            && $shift->register !== null
            && $this->activeStores($actor, pos: $pos)->whereKey($shift->register->store_id)->exists();
    }

    public function canReturnCashInShift(User $actor, SalesOrder $order, ?CashRegisterShift $shift): bool
    {
        return $shift !== null && $shift->closed_at === null && $shift->opened_at !== null
            && $shift->opened_at->lte(now())
            && $shift->register?->status === CashRegisterStatus::ACTIVE
            && $shift->register->store_id === $order->store_id
            && $this->canReceiveInShift($actor, $shift);
    }

    private function isProvenDelivered(SalesOrder $order): bool
    {
        return $order->fulfilled_at !== null
            && in_array($order->status, [SalesOrderStatus::FULFILLED, SalesOrderStatus::COMPLETED], true);
    }

    private function hasManagementAccess(User $actor, SalesOrder $order): bool
    {
        return $actor->can(PermissionsEnum::SALES_MANAGE->value) && $this->canView($actor, $order);
    }
}
