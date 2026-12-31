<?php

declare(strict_types=1);

namespace App\Http\Resources\ActivityLog;

use App\Enums\PermissionsEnum;
use App\Models\User;
use App\Services\AccessAdministrationAuditService as Audit;
use Spatie\Activitylog\Models\Activity;
use Spatie\Permission\Models\Role;

final class AccessAdministrationProjection
{
    /** @return array{description: string, context: array<string, list<int>|list<string>>}|null */
    public static function project(Activity $activity): ?array
    {
        if ($activity->log_name !== Audit::LOG_NAME) {
            return null;
        }

        $description = match ([$activity->subject_type, $activity->event]) {
            [Role::class, Audit::ROLE_CREATED] => 'Role created',
            [Role::class, Audit::ROLE_UPDATED] => 'Role updated',
            [Role::class, Audit::ROLE_DELETED] => 'Role deleted',
            [User::class, Audit::USER_ROLES_CHANGED] => 'User role memberships changed',
            default => null,
        };
        if ($description === null) {
            return null;
        }

        $properties = $activity->properties ?? collect();
        $context = $activity->event === Audit::USER_ROLES_CHANGED
            ? [
                'roles_added' => self::ids($properties->get('roles_added')),
                'roles_removed' => self::ids($properties->get('roles_removed')),
            ]
            : [
                'permissions_added' => self::permissions($properties->get('permissions_added')),
                'permissions_removed' => self::permissions($properties->get('permissions_removed')),
                'members_added' => self::ids($properties->get('members_added')),
                'members_removed' => self::ids($properties->get('members_removed')),
            ];

        return ['description' => $description, 'context' => $context];
    }

    /** @return list<int> */
    private static function ids(mixed $value): array
    {
        return is_array($value) && array_is_list($value)
            ? array_values(array_filter($value, static fn (mixed $item): bool => is_int($item) && $item > 0))
            : [];
    }

    /** @return list<string> */
    private static function permissions(mixed $value): array
    {
        return is_array($value) && array_is_list($value)
            ? array_values(array_filter($value, static fn (mixed $item): bool => is_string($item) && PermissionsEnum::tryFrom($item) !== null))
            : [];
    }
}
