<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\Store;
use App\Models\User;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

final class UserService
{
    /**
     * Explicit safe user attributes permitted in manual audit payloads.
     *
     * @var list<string>
     */
    private const SAFE_AUDIT_ATTRIBUTES = [
        'first_name',
        'last_name',
        'email',
        'username',
        'phone',
        'status',
        'date_of_birth',
        'locale',
        'theme',
    ];

    /**
     * Whitelist of user-facing sort keys mapped to real DB columns.
     * Unknown keys fall back to a safe default column.
     */
    private const SORT_COLUMN_MAP = [
        'first_name' => 'first_name',
        'last_name' => 'last_name',
        'email' => 'email',
        'username' => 'username',
        'status' => 'status',
        'created_at' => 'created_at',
        'updated_at' => 'updated_at',
    ];

    public function __construct(
        private readonly CredentialAuditService $credentialAudit,
        private readonly AccessAdministrationAuditService $accessAudit,
        private readonly AccessAdministrationWriteCoordinator $accessWrites,
    ) {}

    /**
     * Paginated, filtered and sorted list of users.
     *
     * @return LengthAwarePaginator<int, User>
     */
    public function list(
        string $status = 'all',
        string $orderBy = 'first_name',
        string $orderDirection = 'asc',
        int $perPage = 10,
        ?string $filter = null,
    ): LengthAwarePaginator {
        $sortColumn = self::SORT_COLUMN_MAP[$orderBy] ?? 'created_at';
        $direction = mb_strtolower($orderDirection) === 'desc' ? 'desc' : 'asc';

        return User::query()
            ->with(['roles'])
            ->when(
                $filter !== null && $filter !== '',
                fn ($q) => $q->where(fn ($q) => $q
                    ->where('first_name', 'like', "%{$filter}%")
                    ->orWhere('last_name', 'like', "%{$filter}%")
                    ->orWhere('email', 'like', "%{$filter}%")
                )
            )
            ->when($status === 'archived', fn ($q) => $q->onlyTrashed())
            ->when($status !== 'all' && $status !== 'archived', fn ($q) => $q->where('status', $status))
            ->orderBy($sortColumn, $direction)
            ->paginate($perPage)
            ->withQueryString();
    }

    /**
     * Create a new user, assign role and stores within a transaction.
     *
     * @param  array<string, mixed>  $data
     */
    public function create(array $data): User
    {
        return $this->accessWrites->transaction(function () use ($data): User {
            $user = User::create([
                'first_name' => $data['first_name'],
                'last_name' => $data['last_name'],
                'email' => $data['email'],
                'username' => $data['username'],
                'password' => $data['password'],
                'phone' => $data['phone'] ?? null,
                'status' => $data['status'],
                'date_of_birth' => $data['date_of_birth'] ?? null,
                'additional_properties' => $data['additional_properties'] ?? null,
            ]);
            $user->forceFill(['must_change_password' => true])->save();

            if (isset($data['role'])) {
                $user->assignRole($data['role']);
                $this->accessAudit->recordUserRoles($user, []);
            } elseif (isset($data['roles'])) {
                $user->syncRoles($data['roles']);
                $this->accessAudit->recordUserRoles($user, []);
            }

            if (! empty($data['store_ids'])) {
                $user->stores()->attach($data['store_ids']);
            }

            activity('users')
                ->performedOn($user)
                ->causedBy(auth()->user())
                ->withProperties(['status' => $user->status])
                ->log('created');

            return $user->load(['roles', 'stores']);
        }, isset($data['role']) || isset($data['roles']));
    }

    /**
     * Update a user's profile, roles and stores.
     *
     * @param  array<string, mixed>  $data
     */
    public function update(User $user, array $data): User
    {
        return $this->accessWrites->transaction(function () use ($user, $data): User {
            $user = User::withTrashed()->whereKey($user->getKey())->lockForUpdate()->firstOrFail();

            $user->update([
                'first_name' => $data['first_name'] ?? $user->first_name,
                'last_name' => $data['last_name'] ?? $user->last_name,
                'email' => $data['email'] ?? $user->email,
                'username' => $data['username'] ?? $user->username,
                'phone' => $data['phone'] ?? $user->phone,
                'status' => $data['status'] ?? $user->status,
                'date_of_birth' => $data['date_of_birth'] ?? $user->date_of_birth,
                'additional_properties' => $data['additional_properties'] ?? $user->additional_properties,
            ]);

            $auditProperties = Arr::only($user->getChanges(), self::SAFE_AUDIT_ATTRIBUTES);

            if (isset($data['password']) && $data['password'] !== '') {
                $user->forceFill([
                    'password' => $data['password'],
                    'must_change_password' => (bool) ($data['require_password_change'] ?? false),
                    'admin_password_generation' => (string) Str::uuid(),
                    'remember_token' => Str::random(60),
                ])->save();

                if ($user->wasChanged('password')) {
                    $auditProperties['password_changed'] = true;
                }
                $this->credentialAudit->record($user, 'admin_replacement', auth()->user());
            }

            if (isset($data['role'])) {
                $before = $this->accessAudit->userRoles($user);
                $user->syncRoles([$data['role']]);
                $this->accessAudit->recordUserRoles($user, $before);
            } elseif (array_key_exists('roles', $data)) {
                $before = $this->accessAudit->userRoles($user);
                $user->syncRoles($data['roles']);
                $this->accessAudit->recordUserRoles($user, $before);
            }

            if (array_key_exists('store_ids', $data)) {
                $user->stores()->sync($data['store_ids'] ?? []);
            }

            activity('users')
                ->performedOn($user)
                ->causedBy(auth()->user())
                ->withProperties($auditProperties)
                ->log('updated');

            return $user->load(['roles', 'stores']);
        }, isset($data['role']) || array_key_exists('roles', $data));
    }

    public function changeRequiredPassword(User $actor, string $currentPassword, string $password): void
    {
        DB::transaction(function () use ($actor, $currentPassword, $password): void {
            $user = User::query()->whereKey($actor->getKey())->lockForUpdate()->firstOrFail();
            if ($user->status !== 'active' || ! $user->roles()->exists()) {
                abort(403);
            }

            if (! $user->must_change_password || ! Hash::check($currentPassword, $user->password)) {
                throw ValidationException::withMessages(['current_password' => 'The current password is incorrect.']);
            }

            if (Hash::check($password, $user->password)) {
                throw ValidationException::withMessages(['password' => 'The new password must differ from the current password.']);
            }

            $user->forceFill(['password' => $password, 'must_change_password' => false])->save();
            $this->credentialAudit->record($user, 'own_change', $user);
        });
    }

    public function resetRecoveredPassword(User $user, string $password): User
    {
        return DB::transaction(function () use ($user, $password): User {
            $user = User::query()->whereKey($user->getKey())->lockForUpdate()->firstOrFail();
            $user->forceFill([
                'password' => $password,
                'must_change_password' => false,
                'remember_token' => Str::random(60),
            ])->save();
            $this->credentialAudit->record($user, 'email_recovery', null);

            return $user;
        });
    }

    /**
     * Update only the user's status.
     */
    public function updateStatus(User $user, string $status): User
    {
        $oldStatus = $user->status;

        $user->update(['status' => $status]);

        activity('users')
            ->performedOn($user)
            ->causedBy(auth()->user())
            ->withProperties(['old_status' => $oldStatus, 'status' => $status])
            ->log('status_changed');

        return $user;
    }

    /**
     * Assign a store to a user.
     */
    public function assignStore(User $user, Store $store): User
    {
        if (! $user->stores()->where('stores.id', $store->id)->exists()) {
            $user->stores()->attach($store->id);
        }

        activity('users')
            ->performedOn($user)
            ->causedBy(auth()->user())
            ->withProperties(['store_id' => $store->id, 'store_name' => $store->name])
            ->log('store_assigned');

        return $user->load(['roles', 'stores']);
    }

    /**
     * Remove a store assignment from a user.
     */
    public function removeStore(User $user, Store $store): void
    {
        $user->stores()->detach($store->id);

        activity('users')
            ->performedOn($user)
            ->causedBy(auth()->user())
            ->withProperties(['store_id' => $store->id, 'store_name' => $store->name])
            ->log('store_removed');
    }

    /**
     * Soft-delete a user and set status to archived.
     */
    public function delete(User $user): void
    {
        DB::transaction(function () use ($user): void {
            $user->update(['status' => 'archived']);
            $user->delete();

            activity('users')
                ->performedOn($user)
                ->causedBy(auth()->user())
                ->withProperties(['status' => 'archived'])
                ->log('deleted');
        });
    }
}
