<?php

declare(strict_types=1);

namespace App\Services;

use App\Enums\RolesEnum;
use App\Models\User;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

final class RoleService
{
    /**
     * Whitelist of user-facing sort keys mapped to real DB columns.
     * Unknown keys fall back to a safe default column.
     */
    private const SORT_COLUMN_MAP = [
        'name' => 'name',
        'created_at' => 'created_at',
        'updated_at' => 'updated_at',
    ];

    public function __construct(
        private readonly AccessAdministrationAuditService $accessAudit,
        private readonly AccessAdministrationWriteCoordinator $accessWrites,
    ) {}

    /**
     * Paginated, filtered and sorted list of roles.
     *
     * @return LengthAwarePaginator<int, Role>
     */
    public function list(
        string $orderBy = 'name',
        string $orderDirection = 'asc',
        int $perPage = 10,
        ?string $filter = null,
    ): LengthAwarePaginator {
        $sortColumn = self::SORT_COLUMN_MAP[$orderBy] ?? 'created_at';
        $direction = mb_strtolower($orderDirection) === 'desc' ? 'desc' : 'asc';

        return Role::query()
            ->orderBy($sortColumn, $direction)
            ->when($filter !== null && $filter !== '', fn ($q) => $q->where('name', 'like', '%' . $filter . '%'))
            ->paginate($perPage)
            ->withQueryString();
    }

    /**
     * @param  LengthAwarePaginator<int, Role>  $roles
     * @return array<int, array{protected: bool, occupied: bool}>
     */
    public function listStates(LengthAwarePaginator $roles): array
    {
        $keys = array_map(fn (Role $role) => $role->getKey(), $roles->items());
        $roleKey = app(PermissionRegistrar::class)->pivotRole;
        $occupied = $this->memberships()->whereIn($roleKey, $keys)->distinct()->pluck($roleKey)->flip();
        $states = [];
        foreach ($roles->items() as $role) {
            $states[$role->getKey()] = [
                'protected' => $this->isProtected($role),
                'occupied' => $occupied->has($role->getKey()),
            ];
        }

        return $states;
    }

    /**
     * @return list<array{id: int, full_name: string, email: string, status: string}>
     */
    public function getAssignedUsers(Role $role): array
    {
        return $role->users()->get(['users.id', 'users.first_name', 'users.last_name', 'users.email', 'users.status'])
            ->map(fn (User $user) => [
                'id' => $user->id,
                'full_name' => $user->full_name,
                'email' => $user->email,
                'status' => $user->status,
            ])->all();
    }

    /**
     * Get all users available for role assignment.
     *
     * @return Collection<int, User>
     */
    public function getAvailableUsers(): Collection
    {
        return User::select('id', 'first_name', 'last_name', 'email', 'status')
            ->selectRaw("CONCAT(first_name, ' ', last_name) as full_name")
            ->orderBy('first_name')
            ->get();
    }

    /**
     * Get all permissions ordered by category and name.
     *
     * @return Collection<int, Permission>
     */
    public function getAvailablePermissions(): Collection
    {
        return Permission::query()
            ->select('id', 'name', 'category')
            ->orderBy('category')
            ->orderBy('name')
            ->get();
    }

    /**
     * Create a new role and sync its permissions and users.
     *
     * @param  array<string, mixed>  $data
     */
    public function create(array $data): Role
    {
        return $this->accessWrites->transaction(function () use ($data): Role {
            $users = $this->memberIds($data['users'] ?? null);
            $role = new Role([
                'name' => $data['name'],
                'guard_name' => 'web',
            ]);

            $role->save();

            if (isset($data['permissions'])) {
                $role->syncPermissions($data['permissions']);
            }

            if ($users !== null) {
                $role->users()->sync($users);
            }

            $this->accessAudit->recordRole($role, null, $this->accessAudit->roleState($role));
            DB::afterCommit(fn () => app(PermissionRegistrar::class)->forgetCachedPermissions());

            return $role;
        });
    }

    /**
     * Update a role's name, permissions and users.
     *
     * @param  array<string, mixed>  $data
     */
    public function update(Role $role, array $data): Role
    {
        return $this->accessWrites->transaction(function () use ($role, $data): Role {
            $role = $this->lockRole($role);
            $protected = $this->isProtected($role);
            $permissions = $data['permissions'] ?? null;
            $users = $this->memberIds($data['users'] ?? null);

            if ($protected) {
                $permissions = $this->protectedPermissionAdditions($role, $data['name'], $permissions);

                if ($users !== null && User::query()->whereKey($users)->where('status', 'active')->doesntExist()) {
                    throw new InvalidArgumentException(__('Keep at least one active, non-archived superadministrator assigned.'));
                }
            }

            $before = $this->accessAudit->roleState($role);
            $role->update(['name' => $data['name']]);

            if ($permissions !== null) {
                if ($protected) {
                    $role->givePermissionTo($permissions);
                } else {
                    $role->syncPermissions($permissions);
                }
            }

            if ($users !== null) {
                // The role editor does not expose archived members for removal.
                $archived = $role->users()->onlyTrashed()->pluck('users.id')->all();
                $role->users()->sync(array_merge($users, $archived));
            }

            $this->accessAudit->recordRole($role, $before, $this->accessAudit->roleState($role));
            DB::afterCommit(fn () => app(PermissionRegistrar::class)->forgetCachedPermissions());

            return $role;
        });
    }

    public function delete(Role $role): void
    {
        $this->accessWrites->transaction(function () use ($role): void {
            $role = $this->lockRole($role);

            if ($this->isProtected($role)) {
                throw new InvalidArgumentException(__('The superadministrator role cannot be deleted.'));
            }

            if ($this->memberships()->where(app(PermissionRegistrar::class)->pivotRole, $role->getKey())->exists()) {
                throw new InvalidArgumentException(__('Remove all members before deleting this role, including inactive or archived members.'));
            }

            $before = $this->accessAudit->roleState($role);
            $role->delete();
            $this->accessAudit->recordRole($role, $before, null);
            DB::afterCommit(fn () => app(PermissionRegistrar::class)->forgetCachedPermissions());
        });
    }

    public function isProtected(Role $role): bool
    {
        return $role->guard_name === 'web' && $role->name === RolesEnum::ADMIN->value;
    }

    /**
     * @param  array<mixed>|null  $users
     * @return list<int>|null
     */
    private function memberIds(?array $users): ?array
    {
        if ($users === null) {
            return null;
        }

        // Eloquent sync also accepts pivot attributes; only pass normalized user IDs.
        $ids = [];
        foreach ($users as $user) {
            if (is_int($user) || (is_string($user) && ctype_digit($user))) {
                $id = (int) $user;
                if ($id > 0 && (string) $id === mb_ltrim((string) $user, '0')) {
                    $ids[] = $id;

                    continue;
                }
            }

            throw new InvalidArgumentException(__('Select users from the role member list.'));
        }

        return $ids;
    }

    private function lockRole(Role $role): Role
    {
        return $role->newQuery()->lockForUpdate()->findOrFail($role->getKey());
    }

    private function memberships(): Builder
    {
        // Soft deletes and model/guard scopes must not hide memberships.
        return DB::table(config('permission.table_names.model_has_roles'));
    }

    /**
     * @param  array<string>|null  $requested
     * @return array<string>|null
     */
    private function protectedPermissionAdditions(Role $role, string $name, ?array $requested): ?array
    {
        if ($name !== $role->name) {
            throw new InvalidArgumentException(__('Keep the existing name of the superadministrator role.'));
        }

        if ($requested === null) {
            return null;
        }

        $granted = $role->permissions()->pluck('name')->all();
        if (array_diff($granted, $requested) !== []) {
            throw new InvalidArgumentException(__('Keep every permission currently granted to the superadministrator role.'));
        }

        $additions = array_diff($requested, $granted);

        return $additions === [] ? null : $additions;
    }
}
