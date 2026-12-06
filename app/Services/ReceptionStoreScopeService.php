<?php

declare(strict_types=1);

namespace App\Services;

use App\Enums\RolesEnum;
use App\Models\Store;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use InvalidArgumentException;

final class ReceptionStoreScopeService
{
    /** @return Builder<Store> */
    public function query(User $actor): Builder
    {
        return Store::withTrashed()
            ->when(! $actor->hasRole(RolesEnum::ADMIN->value), fn ($query) => $query
                ->whereHas('users', fn ($users) => $users->where('users.id', $actor->id)));
    }

    /** @return Collection<int, Store> */
    public function stores(User $actor, bool $eligibleOnly = false): Collection
    {
        return $this->query($actor)
            ->when($eligibleOnly, fn ($query) => $query->whereNull('stores.deleted_at')->where('stores.status', 'active'))
            ->orderBy('name')->get(['stores.id', 'stores.name']);
    }

    public function canAccess(User $actor, int $storeId): bool
    {
        return $this->query($actor)->whereKey($storeId)->exists();
    }

    public function assertAccess(User $actor, int $storeId): void
    {
        abort_unless($this->canAccess($actor, $storeId), 403);
    }

    public function assertEligible(User $actor, int $storeId): void
    {
        $this->assertAccess($actor, $storeId);

        if (! $this->query($actor)->whereKey($storeId)->whereNull('stores.deleted_at')->where('stores.status', 'active')->exists()) {
            throw new InvalidArgumentException('The destination store is not eligible.');
        }
    }
}
