<?php

declare(strict_types=1);

namespace App\Services;

use App\Enums\CashRegisterShiftStatus;
use App\Enums\CashRegisterStatus;
use App\Enums\PermissionsEnum;
use App\Models\CashRegister;
use App\Models\CashRegisterShift;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use InvalidArgumentException;

/** Decisions for actors already checked by the account access middleware. */
final class ShiftAccessService
{
    private const PEER_MANAGEMENT_GRANTS = [
        PermissionsEnum::SHIFTS_VIEW->value,
        PermissionsEnum::SHIFTS_VIEW_ALL->value,
        PermissionsEnum::SHIFTS_MANAGE->value,
    ];

    public function __construct(private readonly ReportingScopeService $scope) {}

    public function canViewHistory(User $actor): bool
    {
        return $actor->can(PermissionsEnum::SHIFTS_VIEW->value);
    }

    /** @return Builder<CashRegisterShift> */
    public function visibleShifts(User $actor, ?int $storeId = null): Builder
    {
        if (! $this->canViewHistory($actor)) {
            return CashRegisterShift::query()->whereKey([]);
        }

        return $this->shiftsInScope($actor, $actor->can(PermissionsEnum::SHIFTS_VIEW_ALL->value), $storeId);
    }

    public function canViewShift(User $actor, CashRegisterShift $shift): bool
    {
        return $this->visibleShifts($actor)->whereKey($shift->id)->exists();
    }

    /** @return array{opening: bool, movements: bool} */
    public function correctionRights(User $actor, CashRegisterShift $shift): array
    {
        // Read direct and role grants from the actor, not the registrar's cached role mapping.
        $permissions = $actor->loadMissing('permissions')->getAllPermissions()->where('guard_name', 'web')->pluck('name');
        $opening = $permissions->contains(PermissionsEnum::SHIFTS_VIEW->value)
            && $permissions->contains(PermissionsEnum::SHIFTS_MANAGE->value)
            && $this->shiftsInScope($actor, $permissions->contains(PermissionsEnum::SHIFTS_VIEW_ALL->value))
                ->whereKey($shift->id)->exists();

        return ['opening' => $opening, 'movements' => $opening && $permissions->contains(PermissionsEnum::CASH_MOVEMENTS_CREATE->value)];
    }

    public function canOpen(User $actor, bool $pos = false): bool
    {
        return $actor->can(PermissionsEnum::SHIFTS_OPEN->value)
            && (! $pos || $actor->can(PermissionsEnum::POS_ACCESS->value));
    }

    /** @return Builder<CashRegister> */
    public function availableRegisters(User $actor, bool $pos = false): Builder
    {
        $query = CashRegister::query();
        if (! $this->canOpen($actor, $pos)) {
            return $query->whereKey([]);
        }

        return $query->whereIn('store_id', $this->scope->storeIds($actor))
            ->whereHas('store', fn ($stores) => $stores->where('status', 'active'))
            ->where('status', CashRegisterStatus::ACTIVE)
            ->whereDoesntHave('currentShift');
    }

    /** Register status and occupancy remain business guards in the opening transaction. */
    public function assertCanOpen(User $actor, CashRegister $register, bool $pos = false): void
    {
        abort_unless($this->canOpen($actor, $pos), 403);
        abort_unless(in_array($register->store_id, $this->scope->storeIds($actor), true), $pos ? 404 : 403);

        if (! $register->store()->where('status', 'active')->exists()) {
            throw new InvalidArgumentException('Cannot open a shift in an inactive store.');
        }
    }

    public function canAccessPosShift(User $actor, CashRegisterShift $shift): bool
    {
        return $shift->user_id === $actor->id
            && $shift->status === CashRegisterShiftStatus::OPEN
            && $actor->can(PermissionsEnum::POS_ACCESS->value)
            && $this->inShiftStore($actor, $shift);
    }

    public function canMove(User $actor, CashRegisterShift $shift, bool $pos = false): bool
    {
        return (! $pos || $actor->can(PermissionsEnum::POS_ACCESS->value))
            && $actor->can(PermissionsEnum::CASH_MOVEMENTS_CREATE->value)
            && ($shift->user_id === $actor->id || $this->canManagePeer($actor))
            && $this->inShiftStore($actor, $shift);
    }

    /** Authorizes the path, leaving terminal-state and draft guards to the transition. */
    public function canClose(User $actor, CashRegisterShift $shift, bool $exceptional = false, bool $pos = false): bool
    {
        $own = $shift->user_id === $actor->id;
        if (! $own && (! $exceptional || $pos)) {
            return false;
        }

        // At confirmation the actor is freshly loaded; read role grants without the request cache.
        $grants = $actor->loadMissing('permissions')->getAllPermissions()->where('guard_name', 'web')->pluck('name');
        $required = $own
            ? [$exceptional ? PermissionsEnum::SHIFTS_MANAGE->value : PermissionsEnum::SHIFTS_CLOSE->value]
            : self::PEER_MANAGEMENT_GRANTS;

        if ($pos) {
            $required[] = PermissionsEnum::POS_ACCESS->value;
        }

        return collect($required)->diff($grants)->isEmpty() && $this->inShiftStore($actor, $shift);
    }

    public function findOwnOpenShift(User $actor): ?CashRegisterShift
    {
        return CashRegisterShift::query()
            ->where('user_id', $actor->id)
            ->where('status', CashRegisterShiftStatus::OPEN)
            ->latest('opened_at')
            ->first();
    }

    /** @return Builder<CashRegisterShift> */
    private function shiftsInScope(User $actor, bool $viewAll, ?int $storeId = null): Builder
    {
        $storeIds = $this->scope->storeIds($actor, $storeId);

        return CashRegisterShift::query()
            ->whereHas('register', fn ($registers) => $registers->whereIn('store_id', $storeIds))
            ->when(! $viewAll, fn ($shifts) => $shifts->where('cash_register_shifts.user_id', $actor->id));
    }

    private function canManagePeer(User $actor): bool
    {
        return $actor->can(self::PEER_MANAGEMENT_GRANTS);
    }

    private function inShiftStore(User $actor, CashRegisterShift $shift): bool
    {
        return $shift->register()->whereIn('store_id', $this->scope->storeIds($actor))->exists();
    }
}
