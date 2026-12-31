<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\Store;
use App\Models\User;
use App\Support\StoreIdentityName;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use LogicException;

final class StoreService
{
    /**
     * Whitelist of user-facing sort keys mapped to real DB columns.
     * Unknown keys fall back to a safe default column.
     */
    private const SORT_COLUMN_MAP = [
        'name' => 'name',
        'code' => 'code',
        'status' => 'status',
        'created_at' => 'created_at',
        'updated_at' => 'updated_at',
    ];

    /**
     * Paginated, filtered and sorted list of stores.
     *
     * @return LengthAwarePaginator<int, Store>
     */
    public function list(
        string $status = 'all',
        string $orderBy = 'name',
        string $orderDirection = 'asc',
        int $perPage = 20,
        ?string $filter = null,
    ): LengthAwarePaginator {
        $sortColumn = self::SORT_COLUMN_MAP[$orderBy] ?? 'created_at';
        $direction = mb_strtolower($orderDirection) === 'desc' ? 'desc' : 'asc';

        return Store::query()
            ->withCount('users')
            ->when(
                $filter !== null && $filter !== '',
                fn ($q) => $q->where(fn ($q) => $q
                    ->where('name', 'like', "%{$filter}%")
                    ->orWhere('code', 'like', "%{$filter}%")
                )
            )
            ->when($status === 'archived', fn ($q) => $q->onlyTrashed())
            ->when($status !== 'all' && $status !== 'archived', fn ($q) => $q->where('status', $status))
            ->orderBy($sortColumn, $direction)
            ->paginate($perPage)
            ->withQueryString();
    }

    /**
     * Create a new store within a transaction.
     *
     * @param  array<string, mixed>  $data
     */
    public function create(array $data): Store
    {
        return DB::transaction(function () use ($data): Store {
            $this->lockIdentityWrites();

            $data['code'] = mb_strtoupper($data['code']);
            $data += ['status' => 'active'];
            $this->validateIdentity($data['name'], $data['code']);

            $store = Store::create($data);

            activity('store')
                ->performedOn($store)
                ->causedBy(auth()->user())
                ->withProperties(['status' => $store->status])
                ->log('created');

            return $store;
        });
    }

    /**
     * Update a store within a transaction.
     *
     * @param  array<string, mixed>  $data
     */
    public function update(Store $store, array $data): Store
    {
        return DB::transaction(function () use ($store, $data): Store {
            $this->lockIdentityWrites();

            if (isset($data['code'])) {
                $data['code'] = mb_strtoupper($data['code']);
            }
            $this->validateIdentity($data['name'] ?? null, $data['code'] ?? null, $store);

            $users = $data['users'] ?? null;
            unset($data['users']);

            $store->update($data);

            if ($users !== null) {
                $store->users()->sync($users);
            }

            activity('store')
                ->performedOn($store)
                ->causedBy(auth()->user())
                ->withProperties($store->getChanges())
                ->log('updated');

            return $store->load('users');
        });
    }

    /**
     * Soft-delete a store.
     */
    public function delete(Store $store): void
    {
        DB::transaction(function () use ($store): void {
            $store->delete();

            activity('store')
                ->performedOn($store)
                ->causedBy(auth()->user())
                ->log('deleted');
        });
    }

    /**
     * Restore a soft-deleted store.
     */
    public function restore(Store $store): void
    {
        DB::transaction(function () use ($store): void {
            $store->restore();
            $store->update(['status' => 'active']);

            activity('store')
                ->performedOn($store)
                ->causedBy(auth()->user())
                ->withProperties(['status' => 'active'])
                ->log('restored');
        });
    }

    /**
     * Update only the store's status.
     */
    public function updateStatus(Store $store, string $status): Store
    {
        $oldStatus = $store->status;

        $store->update(['status' => $status]);

        activity('store')
            ->performedOn($store)
            ->causedBy(auth()->user())
            ->withProperties(['old_status' => $oldStatus, 'status' => $status])
            ->log('status_changed');

        return $store;
    }

    /**
     * Assign a user to a store.
     */
    public function assignUser(Store $store, User $user): Store
    {
        if ($store->users()->where('users.id', $user->id)->exists()) {
            return $store;
        }

        $store->users()->attach($user->id);

        activity('store')
            ->performedOn($store)
            ->causedBy(auth()->user())
            ->withProperties(['user_id' => $user->id, 'user_name' => $user->full_name])
            ->log('user_assigned');

        return $store->load('users');
    }

    /**
     * Remove a user from a store.
     */
    public function removeUser(Store $store, User $user): void
    {
        $store->users()->detach($user->id);

        activity('store')
            ->performedOn($store)
            ->causedBy(auth()->user())
            ->withProperties(['user_id' => $user->id, 'user_name' => $user->full_name])
            ->log('user_removed');
    }

    private function lockIdentityWrites(): void
    {
        // A real write serializes identity changes on SQLite as well as InnoDB.
        $updated = DB::table('store_identity_locks')->where('id', 1)
            ->update(['token' => DB::raw('1 - token')]);

        if ($updated !== 1) {
            throw new LogicException('The store identity lock row is missing.');
        }
    }

    private function validateIdentity(?string $name, ?string $code, ?Store $store = null): void
    {
        $others = Store::withTrashed();
        if ($store !== null) {
            $others->whereKeyNot($store->getKey());
        }

        $errors = [];
        if ($name !== null) {
            $key = StoreIdentityName::key($name);
            foreach ((clone $others)->select(['id', 'name'])->lazyById() as $other) {
                if (StoreIdentityName::key($other->name) === $key) {
                    $errors['name'] = __('The name has already been taken.');
                    break;
                }
            }
        }

        // Compare the stored form using the same column collation as the unique index.
        if ($code !== null && $others->where('code', $code)->exists()) {
            $errors['code'] = __('This code is already reserved.');
        }

        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }
    }
}
