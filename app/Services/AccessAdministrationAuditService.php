<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\User;
use Spatie\Permission\Models\Role;

final class AccessAdministrationAuditService
{
    public const LOG_NAME = 'access_administration';

    public const ROLE_CREATED = 'access_role_created';

    public const ROLE_UPDATED = 'access_role_updated';

    public const ROLE_DELETED = 'access_role_deleted';

    public const USER_ROLES_CHANGED = 'access_user_roles_changed';

    /** @return array{name: string, permissions: list<string>, members: list<int>} */
    public function roleState(Role $role): array
    {
        $members = $role->users();
        $memberKey = $members->getRelatedPivotKeyName();

        return [
            'name' => $role->name,
            'permissions' => array_values($role->permissions()->orderBy('permissions.name')->pluck('permissions.name')->map(static fn (mixed $name): string => (string) $name)->all()),
            // The membership remains on the pivot after a user is archived.
            'members' => array_values($members->newPivotQuery()->orderBy($memberKey)->pluck($memberKey)->map(static fn (mixed $id): int => (int) $id)->all()),
        ];
    }

    /** @return list<int> */
    public function userRoles(User $user): array
    {
        return array_values($user->roles()->orderBy('roles.id')->pluck('roles.id')->map(static fn (mixed $id): int => (int) $id)->all());
    }

    /**
     * @param  array{name: string, permissions: list<string>, members: list<int>}|null  $before
     * @param  array{name: string, permissions: list<string>, members: list<int>}|null  $after
     */
    public function recordRole(Role $role, ?array $before, ?array $after): void
    {
        if ($before === $after) {
            return;
        }

        $event = match (true) {
            $before === null => self::ROLE_CREATED,
            $after === null => self::ROLE_DELETED,
            default => self::ROLE_UPDATED,
        };
        activity(self::LOG_NAME)
            ->performedOn($role)
            ->causedBy(auth()->user())
            ->event($event)
            ->withProperties([
                'permissions_added' => $this->added($before['permissions'] ?? [], $after['permissions'] ?? []),
                'permissions_removed' => $this->added($after['permissions'] ?? [], $before['permissions'] ?? []),
                'members_added' => $this->added($before['members'] ?? [], $after['members'] ?? []),
                'members_removed' => $this->added($after['members'] ?? [], $before['members'] ?? []),
            ])
            ->log($event);
    }

    /** @param list<int> $before */
    public function recordUserRoles(User $user, array $before): void
    {
        $after = $this->userRoles($user);
        if ($before === $after) {
            return;
        }

        activity(self::LOG_NAME)
            ->performedOn($user)
            ->causedBy(auth()->user())
            ->event(self::USER_ROLES_CHANGED)
            ->withProperties([
                'roles_added' => $this->added($before, $after),
                'roles_removed' => $this->added($after, $before),
            ])
            ->log(self::USER_ROLES_CHANGED);
    }

    /**
     * @template T of int|string
     *
     * @param  list<T>  $before
     * @param  list<T>  $after
     * @return list<T>
     */
    private function added(array $before, array $after): array
    {
        return array_values(array_diff($after, $before));
    }
}
