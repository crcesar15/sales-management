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
    public function __construct(private readonly ReportingScopeService $scope) {}

    public function canViewHistory(User $actor): bool
    {
        return $actor->can(PermissionsEnum::SHIFTS_VIEW->value);
    }

    /** @return Builder<CashRegisterShift> */
    public function visibleShifts(User $actor, ?int $storeId = null): Builder
    {
        $query = CashRegisterShift::query();
        if (! $this->canViewHistory($actor)) {
            return $query->whereKey([]);
        }

        $storeIds = $this->scope->storeIds($actor, $storeId);

        return $query->whereHas('register', fn ($registers) => $registers->whereIn('store_id', $storeIds))
            ->when(! $actor->can(PermissionsEnum::SHIFTS_VIEW_ALL->value), fn ($shifts) => $shifts->where('cash_register_shifts.user_id', $actor->id));
    }

    public function canViewShift(User $actor, CashRegisterShift $shift): bool
    {
        return $this->visibleShifts($actor)->whereKey($shift->id)->exists();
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
        if ($pos && ! $actor->can(PermissionsEnum::POS_ACCESS->value)) {
            return false;
        }

        $own = $shift->user_id === $actor->id;
        if ($exceptional) {
            $allowed = $own ? $actor->can(PermissionsEnum::SHIFTS_MANAGE->value) : $this->canManagePeer($actor);
        } else {
            $allowed = $own && $actor->can(PermissionsEnum::SHIFTS_CLOSE->value);
        }

        return $allowed && $this->inShiftStore($actor, $shift);
    }

    public function canReviewOwnPosClose(User $actor, CashRegisterShift $shift): bool
    {
        return $shift->user_id === $actor->id
            && $shift->status === CashRegisterShiftStatus::OPEN
            && ($this->canClose($actor, $shift, pos: true)
                || $this->canClose($actor, $shift, exceptional: true, pos: true));
    }

    private function canManagePeer(User $actor): bool
    {
        return $this->canViewHistory($actor)
            && $actor->can(PermissionsEnum::SHIFTS_VIEW_ALL->value)
            && $actor->can(PermissionsEnum::SHIFTS_MANAGE->value);
    }

    private function inShiftStore(User $actor, CashRegisterShift $shift): bool
    {
        return $shift->register()->whereIn('store_id', $this->scope->storeIds($actor))->exists();
    }
}
