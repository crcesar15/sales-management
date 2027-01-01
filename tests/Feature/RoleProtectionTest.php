<?php

declare(strict_types=1);

use App\Enums\PermissionsEnum;
use App\Enums\RolesEnum;
use App\Enums\UserLocale;
use App\Models\User;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

use function Pest\Laravel\actingAs;

function roleProtectionState(Role $role): array
{
    $current = $role->fresh();

    return $current === null ? [] : [
        $current->getAttributes(),
        $current->permissions()->orderBy('permissions.id')->pluck('permissions.id')->all(),
        $current->users()->withTrashed()->orderBy('users.id')->pluck('users.id')->all(),
    ];
}

it('refuses deletion of an occupied role without changing it', function (string $surface, string $memberState) {
    $actor = User::factory()->create(['locale' => UserLocale::ENGLISH])->assignRole(RolesEnum::ADMIN);
    $role = Role::create(['name' => 'Occupied role']);
    $role->givePermissionTo(PermissionsEnum::BRANDS_VIEW);
    $member = User::factory()->create(['status' => $memberState === 'inactive' ? 'inactive' : 'active'])->assignRole($role);
    if ($memberState === 'archived') {
        $member->delete();
    }
    $before = roleProtectionState($role);
    $message = 'Remove all members before deleting this role, including inactive or archived members.';

    if ($surface === 'web') {
        actingAs($actor)->from(route('roles'))->delete(route('roles.destroy', $role))
            ->assertRedirect(route('roles'))->assertSessionHasErrors(['role' => $message]);
    } else {
        actingAs($actor)->deleteJson(route('api.v1.roles.destroy', $role))
            ->assertUnprocessable()->assertExactJson(['message' => $message]);
    }

    expect(roleProtectionState($role))->toBe($before);
})->with(['web', 'api'])->with(['active', 'inactive', 'archived']);

it('refuses deletion of the protected role even when empty', function (string $surface) {
    $actor = User::factory()->create(['locale' => UserLocale::ENGLISH])->givePermissionTo(PermissionsEnum::ROLES_DELETE);
    $role = Role::findByName(RolesEnum::ADMIN->value, 'web');
    $before = roleProtectionState($role);
    $message = 'The superadministrator role cannot be deleted.';

    if ($surface === 'web') {
        actingAs($actor)->from(route('roles'))->delete(route('roles.destroy', $role))
            ->assertRedirect(route('roles'))->assertSessionHasErrors(['role' => $message]);
    } else {
        actingAs($actor)->deleteJson(route('api.v1.roles.destroy', $role))
            ->assertUnprocessable()->assertExactJson(['message' => $message]);
    }

    expect(roleProtectionState($role))->toBe($before);
})->with(['web', 'api']);

it('refuses protected rename and permission reductions without changing the role', function (string $surface, string $change) {
    $actor = User::factory()->create(['locale' => UserLocale::ENGLISH])->givePermissionTo(PermissionsEnum::ROLES_EDIT);
    $role = Role::findByName(RolesEnum::ADMIN->value, 'web');
    $member = User::factory()->create()->assignRole($role);
    $before = roleProtectionState($role);
    $payload = ['name' => $role->name];
    if ($change === 'rename') {
        $payload['name'] = 'Another name';
        $message = 'Keep the existing name of the superadministrator role.';
    } else {
        $payload['permissions'] = $change === 'empty' ? [] : [PermissionsEnum::BRANDS_VIEW->value];
        $message = 'Keep every permission currently granted to the superadministrator role.';
    }

    if ($surface === 'web') {
        $edit = route('roles.edit', $role);
        actingAs($actor)->from($edit)->put(route('roles.update', $role), $payload + ['users' => [User::factory()->create()->id]])
            ->assertRedirect($edit)->assertSessionHasErrors(['role' => $message]);
    } else {
        actingAs($actor)->putJson(route('api.v1.roles.update', $role), $payload)
            ->assertUnprocessable()->assertExactJson(['message' => $message]);
    }

    expect(roleProtectionState($role))->toBe($before)
        ->and($member->fresh()->hasRole($role))->toBeTrue();
})->with(['web', 'api'])->with(['rename', 'partial', 'empty']);

it('refuses to remove the last active administrator through Roles', function (string $replacementState) {
    $actor = User::factory()->create(['locale' => UserLocale::ENGLISH])->givePermissionTo(PermissionsEnum::ROLES_EDIT);
    $role = Role::findByName(RolesEnum::ADMIN->value, 'web');
    User::factory()->create()->assignRole($role);
    $replacement = User::factory()->create(['status' => $replacementState === 'inactive' ? 'inactive' : 'active']);
    if ($replacementState === 'archived') {
        $replacement->delete();
    }
    $extraGrant = Permission::create(['name' => 'fixture.extra', 'category' => 'fixture']);
    $before = roleProtectionState($role);
    $edit = route('roles.edit', $role);

    actingAs($actor)->from($edit)->put(route('roles.update', $role), [
        'name' => $role->name,
        'permissions' => $role->permissions()->pluck('name')->push($extraGrant->name)->all(),
        'users' => $replacementState === 'none' ? [] : [$replacement->id],
    ])->assertRedirect($edit)->assertSessionHasErrors([
        'role' => 'Keep at least one active, non-archived superadministrator assigned.',
    ]);

    expect(roleProtectionState($role))->toBe($before);
})->with(['none', 'inactive', 'archived']);

it('lets a delegated role editor replace the active administrator without dropping archived memberships or adding unselected grants', function () {
    $actor = User::factory()->create()->givePermissionTo(PermissionsEnum::ROLES_EDIT);
    $role = Role::findByName(RolesEnum::ADMIN->value, 'web');
    $current = User::factory()->create()->assignRole($role);
    $archived = User::factory()->create()->assignRole($role);
    $archived->delete();
    $replacement = User::factory()->create();
    Permission::create(['name' => 'fixture.unselected', 'category' => 'fixture']);
    $before = roleProtectionState($role);

    actingAs($actor)->put(route('roles.update', $role), [
        'name' => $role->name,
        'users' => [(string) $replacement->id],
    ])->assertRedirect(route('roles'))->assertSessionHasNoErrors();

    expect($actor->can(PermissionsEnum::USERS_EDIT->value))->toBeFalse()
        ->and($role->fresh()->name)->toBe(RolesEnum::ADMIN->value)
        ->and(roleProtectionState($role)[1])->toBe($before[1])
        ->and($current->fresh()->hasRole($role))->toBeFalse()
        ->and($replacement->fresh()->hasRole($role))->toBeTrue()
        ->and($archived->fresh()->hasRole($role))->toBeTrue();
});

it('rejects nested membership input without writing a role or changing its memberships', function (string $action) {
    $actor = User::factory()->create(['locale' => UserLocale::ENGLISH])
        ->assignRole(RolesEnum::ADMIN);
    $role = Role::findByName(RolesEnum::ADMIN->value, 'web');
    $before = roleProtectionState($role);
    $member = User::factory()->create();
    $payload = ['users' => [[$member->id]]];

    if ($action === 'create') {
        $create = route('roles.create');
        actingAs($actor)->from($create)->post(route('roles.store'), $payload + ['name' => 'Invalid membership role'])
            ->assertRedirect($create)->assertSessionHasErrors(['role' => 'Select users from the role member list.']);
        expect(Role::query()->where('name', 'Invalid membership role')->exists())->toBeFalse();
    } else {
        $edit = route('roles.edit', $role);
        actingAs($actor)->from($edit)->put(route('roles.update', $role), $payload + ['name' => $role->name])
            ->assertRedirect($edit)->assertSessionHasErrors(['role' => 'Select users from the role member list.']);
    }

    expect(roleProtectionState($role))->toBe($before)
        ->and($member->fresh()->roles()->exists())->toBeFalse();
})->with(['create', 'update']);

it('keeps API membership out of the update contract and preserves omitted protected grants', function () {
    $actor = User::factory()->create()->assignRole(RolesEnum::ADMIN);
    $role = Role::findByName(RolesEnum::ADMIN->value, 'web');
    $before = roleProtectionState($role);

    actingAs($actor)->putJson(route('api.v1.roles.update', $role), ['name' => $role->name, 'users' => []])
        ->assertOk()->assertExactJson($role->fresh()->toArray());

    expect(roleProtectionState($role))->toBe($before);
});

it('lets a delegated editor manage an ordinary role over the web and delete it after explicitly emptying it', function () {
    $actor = User::factory()->create()->givePermissionTo(PermissionsEnum::ROLES_CREATE, PermissionsEnum::ROLES_EDIT, PermissionsEnum::ROLES_DELETE);
    $member = User::factory()->create()->assignRole(RolesEnum::SALESMAN);

    actingAs($actor)->post(route('roles.store'), ['name' => 'Configurable role'])
        ->assertRedirect(route('roles'));
    $role = Role::findByName('Configurable role', 'web');

    actingAs($actor)->put(route('roles.update', $role), [
        'name' => 'Renamed configurable role',
        'permissions' => [PermissionsEnum::BRANDS_VIEW->value],
        'users' => [$member->id],
    ])->assertRedirect(route('roles'))->assertSessionHasNoErrors();
    expect($role->fresh()->name)->toBe('Renamed configurable role')
        ->and($role->fresh()->hasPermissionTo(PermissionsEnum::BRANDS_VIEW))->toBeTrue()
        ->and($member->fresh()->hasRole($role))->toBeTrue()
        ->and($actor->can(PermissionsEnum::BRANDS_VIEW->value))->toBeFalse();

    actingAs($actor)->put(route('roles.update', $role), [
        'name' => $role->fresh()->name,
        'permissions' => [],
        'users' => [],
    ])->assertRedirect(route('roles'))->assertSessionHasNoErrors();
    expect($role->fresh()->permissions()->exists())->toBeFalse()
        ->and($member->fresh()->hasRole($role))->toBeFalse();

    actingAs($actor)->delete(route('roles.destroy', $role))->assertRedirect(route('roles'));
    $this->assertModelMissing($role);
});
