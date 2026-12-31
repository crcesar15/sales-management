<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\User;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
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
     * Get all users available for role assignment.
     *
     * @return Collection<int, User>
     */
    public function getAvailableUsers(): Collection
    {
        return User::select('id', 'first_name', 'last_name', 'email')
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
            $role = new Role([
                'name' => $data['name'],
                'guard_name' => 'web',
            ]);

            $role->save();

            if (isset($data['permissions'])) {
                $role->syncPermissions($data['permissions']);
            }

            if (isset($data['users'])) {
                $role->users()->sync($data['users']);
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
            $role->refresh();
            $before = $this->accessAudit->roleState($role);
            $role->update(['name' => $data['name']]);

            if (isset($data['permissions'])) {
                $role->syncPermissions($data['permissions']);
            }

            if (isset($data['users'])) {
                $role->users()->sync($data['users']);
            }

            $this->accessAudit->recordRole($role, $before, $this->accessAudit->roleState($role));
            DB::afterCommit(fn () => app(PermissionRegistrar::class)->forgetCachedPermissions());

            return $role;
        });
    }

    /**
     * Detach all users from the role and delete it.
     */
    public function delete(Role $role): void
    {
        $this->accessWrites->transaction(function () use ($role): void {
            $role->refresh();
            $before = $this->accessAudit->roleState($role);
            $role->users()->detach();
            $role->delete();
            $this->accessAudit->recordRole($role, $before, null);
            DB::afterCommit(fn () => app(PermissionRegistrar::class)->forgetCachedPermissions());
        });
    }
}
