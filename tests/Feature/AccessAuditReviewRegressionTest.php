<?php

declare(strict_types=1);

use App\Enums\PermissionsEnum;
use App\Enums\UserLocale;
use App\Http\Middleware\HandleInertiaRequests;
use App\Models\User;
use Illuminate\Support\Facades\Auth;
use Illuminate\Testing\TestResponse;
use Spatie\Activitylog\Models\Activity;
use Spatie\Permission\Models\Role;

use function Pest\Laravel\actingAs;

/** @return TestResponse<Illuminate\Http\Response> */
function reviewAccessAuditRows(User $auditor, string $event): TestResponse
{
    return actingAs($auditor)->get(route('activity-logs', ['filter' => $event]), [
        'X-Inertia' => 'true',
        'X-Inertia-Version' => (string) app(HandleInertiaRequests::class)->version(request()),
    ])->assertOk();
}

it('rejects deleting a role with an archived member without mutating or auditing it', function (bool $api) {
    $actor = User::factory()->create(['locale' => UserLocale::ENGLISH]);
    $actor->givePermissionTo(PermissionsEnum::ROLES_DELETE, PermissionsEnum::ACTIVITY_LOGS_VIEW);
    $role = Role::create(['name' => 'synthetic archived membership', 'guard_name' => 'web']);
    $permission = PermissionsEnum::PRODUCTS_VIEW->value;
    $role->givePermissionTo($permission);
    $member = User::factory()->create();
    $member->assignRole($role);
    $member->delete();

    $message = 'Remove all members before deleting this role, including inactive or archived members.';
    if ($api) {
        actingAs($actor)->deleteJson(route('api.v1.roles.destroy', $role))
            ->assertUnprocessable()->assertExactJson(['message' => $message]);
    } else {
        $edit = route('roles.edit', $role);
        actingAs($actor)->from($edit)->delete(route('roles.destroy', $role))
            ->assertRedirect($edit)->assertSessionHasErrors(['role' => $message]);
    }

    $role->refresh();
    expect($role->name)->toBe('synthetic archived membership');
    expect($role->permissions()->pluck('name')->all())->toBe([$permission]);
    $member->refresh();
    expect($member->trashed())->toBeTrue();
    expect($member->roles()->whereKey($role->id)->exists())->toBeTrue();

    reviewAccessAuditRows($actor, 'access_role_deleted')->assertJsonCount(0, 'props.activityLogs.data');
})->with(['web' => false, 'existing role API' => true]);

it('retains an API-accepted Unicode username as an unverified attempt', function () {
    $admin = User::factory()->create();
    $admin->givePermissionTo(PermissionsEnum::USERS_CREATE, PermissionsEnum::ACTIVITY_LOGS_VIEW);
    $username = 'audit-é66';
    $accountPassword = 'SyntheticAccountPassword66';
    actingAs($admin)->postJson(route('api.v1.users.store'), [
        'first_name' => 'Synthetic', 'last_name' => 'Review', 'email' => 'audit-review@example.test',
        'username' => $username, 'status' => 'active', 'password' => $accountPassword, 'password_confirmation' => $accountPassword,
    ])->assertCreated();
    Auth::forgetGuards();
    Auth::shouldUse('web');

    $password = 'SyntheticWrongAuditPassword66';
    $this->postJson(route('login.store'), compact('username', 'password'))->assertUnprocessable()->assertJsonValidationErrors('username');
    $this->assertGuest('web');
    $entry = Activity::query()->where('event', 'login_failed')->sole();
    expect($entry->causer_id)->toBeNull()->and($entry->subject_id)->toBeNull();
    expect($entry->properties?->get('attempted_identifier'))->toBe($username);

    $response = reviewAccessAuditRows($admin, 'login_failed')->assertJsonCount(1, 'props.activityLogs.data')
        ->assertJsonPath('props.activityLogs.data.0.access_actor', 'unverified_attempt')
        ->assertJsonPath('props.activityLogs.data.0.access_context.attempted_identifier', $username);
    foreach ([$password, $accountPassword] as $secret) {
        expect(json_encode([$entry->description, $entry->properties], JSON_THROW_ON_ERROR))->not->toContain($secret);
        $response->assertDontSee($secret);
    }
});
