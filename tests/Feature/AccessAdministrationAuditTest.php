<?php

declare(strict_types=1);

use App\Enums\PermissionsEnum;
use App\Http\Middleware\HandleInertiaRequests;
use App\Models\Store;
use App\Models\User;
use Illuminate\Testing\TestResponse;
use Spatie\Activitylog\Models\Activity;
use Spatie\Permission\Models\Role;

use function Pest\Laravel\actingAs;

/** @return TestResponse<Illuminate\Http\Response> */
function accessAdministrationAudit(User $auditor, string $event): TestResponse
{
    return actingAs($auditor)->get(route('activity-logs', ['filter' => $event]), [
        'X-Inertia' => 'true',
        'X-Inertia-Version' => (string) app(HandleInertiaRequests::class)->version(request()),
    ])->assertOk()->assertHeader('X-Inertia', 'true');
}

it('audits role creation, editing, and deletion with actual permission and membership deltas', function (bool $api) {
    $actor = User::factory()->create();
    $actor->givePermissionTo(PermissionsEnum::ROLES_CREATE, PermissionsEnum::ROLES_EDIT, PermissionsEnum::ROLES_DELETE);
    $auditor = User::factory()->create();
    $auditor->givePermissionTo(PermissionsEnum::ACTIVITY_LOGS_VIEW);
    $auditor->stores()->attach(Store::factory()->create());
    $otherStore = Store::factory()->create();
    $member = User::factory()->create();
    $actor->stores()->attach($otherStore);
    $member->stores()->attach($otherStore);
    $added = PermissionsEnum::PRODUCTS_VIEW->value;
    $replacement = PermissionsEnum::ROLES_VIEW->value;
    $prefix = $api ? 'api.v1.roles' : 'roles';

    $created = actingAs($actor)->postJson(route($prefix . '.store'), [
        'name' => 'synthetic audit role',
        'permissions' => [$added],
        ...($api ? [] : ['users' => [$member->id]]),
    ]);
    $api ? $created->assertCreated() : $created->assertRedirectToRoute('roles');
    $role = Role::findByName('synthetic audit role', 'web');
    expect($role->hasPermissionTo($added, 'web'))->toBeTrue();
    accessAdministrationAudit($auditor, 'access_role_created')
        ->assertJsonCount(1, 'props.activityLogs.data')
        ->assertJsonPath('props.activityLogs.data.0.subject_id', $role->id)
        ->assertJsonPath('props.activityLogs.data.0.causer.id', $actor->id)
        ->assertJsonPath('props.activityLogs.data.0.access_context.permissions_added', [$added])
        ->assertJsonPath('props.activityLogs.data.0.access_context.members_added', $api ? [] : [$member->id]);

    $updated = actingAs($actor)->putJson(route($prefix . '.update', $role), [
        'name' => 'synthetic audit role renamed',
        'permissions' => [$replacement],
        ...($api ? [] : ['users' => []]),
    ]);
    $api ? $updated->assertOk() : $updated->assertRedirectToRoute('roles');
    $role->refresh();
    expect($role->name)->toBe('synthetic audit role renamed');
    expect($role->hasPermissionTo($replacement, 'web'))->toBeTrue();
    expect($role->hasPermissionTo($added, 'web'))->toBeFalse();
    accessAdministrationAudit($auditor, 'access_role_updated')
        ->assertJsonCount(1, 'props.activityLogs.data')
        ->assertJsonPath('props.activityLogs.data.0.subject_id', $role->id)
        ->assertJsonPath('props.activityLogs.data.0.causer.id', $actor->id)
        ->assertJsonPath('props.activityLogs.data.0.access_context.permissions_added', [$replacement])
        ->assertJsonPath('props.activityLogs.data.0.access_context.permissions_removed', [$added])
        ->assertJsonPath('props.activityLogs.data.0.access_context.members_removed', $api ? [] : [$member->id]);

    expect($role->users()->exists())->toBeFalse();
    $deleted = actingAs($actor)->deleteJson(route($prefix . '.destroy', $role));
    $api ? $deleted->assertNoContent() : $deleted->assertRedirectToRoute('roles');
    expect(Role::find($role->id))->toBeNull();
    accessAdministrationAudit($auditor, 'access_role_deleted')
        ->assertJsonCount(1, 'props.activityLogs.data')
        ->assertJsonPath('props.activityLogs.data.0.subject_id', $role->id)
        ->assertJsonPath('props.activityLogs.data.0.causer.id', $actor->id)
        ->assertJsonPath('props.activityLogs.data.0.access_context.permissions_removed', [$replacement])
        ->assertJsonPath('props.activityLogs.data.0.access_context.members_removed', []);

    actingAs($auditor)->getJson(route('products'))->assertForbidden();
    actingAs($actor)->getJson(route('activity-logs'))->assertForbidden();
})->with(['web' => false, 'existing role API' => true]);

it('audits membership changes, not an unchanged role list, through user administration', function () {
    $actor = User::factory()->create();
    $actor->givePermissionTo(PermissionsEnum::USERS_CREATE, PermissionsEnum::USERS_EDIT, PermissionsEnum::ACTIVITY_LOGS_VIEW);
    $first = Role::create(['name' => 'synthetic first role', 'guard_name' => 'web']);
    $second = Role::create(['name' => 'synthetic second role', 'guard_name' => 'web']);
    $userData = [
        'first_name' => 'Synthetic', 'last_name' => 'Membership', 'email' => 'membership@example.test',
        'username' => 'auditmembership', 'status' => 'active',
    ];
    actingAs($actor)->postJson(route('users.store'), [
        ...$userData, 'password' => 'SyntheticMembership91', 'password_confirmation' => 'SyntheticMembership91', 'roles' => [$first->id],
    ])->assertRedirectToRoute('users');
    $user = User::query()->where('email', $userData['email'])->firstOrFail();
    $path = 'props.activityLogs.data.0';
    $event = 'access_user_roles_changed';
    accessAdministrationAudit($actor, $event)
        ->assertJsonCount(1, 'props.activityLogs.data')
        ->assertJsonPath($path . '.subject_id', $user->id)
        ->assertJsonPath($path . '.causer.id', $actor->id)
        ->assertJsonPath($path . '.access_context.roles_added', [$first->id]);

    $this->travel(1)->seconds();
    $update = [...$userData, 'roles' => [$second->id]];
    actingAs($actor)->putJson(route('users.update', $user), $update)->assertRedirectToRoute('users');
    actingAs($actor)->putJson(route('users.update', $user), $update)->assertRedirectToRoute('users');
    expect($user->fresh()?->hasRole($second))->toBeTrue();
    expect($user->fresh()?->hasRole($first))->toBeFalse();
    accessAdministrationAudit($actor, $event)
        ->assertJsonCount(2, 'props.activityLogs.data')
        ->assertJsonPath($path . '.subject_id', $user->id)
        ->assertJsonPath($path . '.causer.id', $actor->id)
        ->assertJsonPath($path . '.access_context.roles_added', [$second->id])
        ->assertJsonPath($path . '.access_context.roles_removed', [$first->id]);
});

it('does not audit rejected role changes as completed, and leaves the role untouched', function () {
    $actor = User::factory()->create();
    $actor->givePermissionTo(PermissionsEnum::ACTIVITY_LOGS_VIEW);
    $role = Role::create(['name' => 'synthetic unchanged role', 'guard_name' => 'web']);
    $permission = PermissionsEnum::PRODUCTS_VIEW->value;
    $role->givePermissionTo($permission);
    $payload = ['name' => 'synthetic denied change', 'permissions' => []];
    actingAs($actor)->putJson(route('roles.update', $role), $payload)->assertForbidden();
    $actor->givePermissionTo(PermissionsEnum::ROLES_EDIT);
    actingAs($actor)->putJson(route('roles.update', $role), [...$payload, 'permissions' => ['invalid.synthetic']])
        ->assertUnprocessable()->assertJsonValidationErrors('permissions.0');
    $role->refresh();
    expect($role->name)->toBe('synthetic unchanged role');
    expect($role->permissions->pluck('name')->all())->toBe([$permission]);
    accessAdministrationAudit($actor, 'access_role_updated')->assertJsonCount(0, 'props.activityLogs.data');
});

it('rolls back role changes together with unsuccessful audit persistence', function () {
    $actor = User::factory()->create();
    $actor->givePermissionTo(PermissionsEnum::ROLES_EDIT, PermissionsEnum::ACTIVITY_LOGS_VIEW);
    $role = Role::create(['name' => 'synthetic rollback role', 'guard_name' => 'web']);
    $permission = PermissionsEnum::PRODUCTS_VIEW->value;
    $role->givePermissionTo($permission);
    Activity::created(function (Activity $activity): void {
        if ($activity->event === 'access_role_updated') {
            throw new RuntimeException('Synthetic audit persistence failure.');
        }
    });

    actingAs($actor)->putJson(route('roles.update', $role), ['name' => 'synthetic rolled-back name', 'permissions' => []])
        ->assertServerError();
    $role->refresh();
    expect($role->name)->toBe('synthetic rollback role');
    expect($role->permissions->pluck('name')->all())->toBe([$permission]);
    accessAdministrationAudit($actor, 'access_role_updated')->assertJsonCount(0, 'props.activityLogs.data');
});
