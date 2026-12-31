<?php

declare(strict_types=1);

use App\Enums\PermissionsEnum;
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

it('includes archived users whose role memberships are actually removed', function (bool $api) {
    $actor = User::factory()->create();
    $actor->givePermissionTo(PermissionsEnum::ROLES_DELETE, PermissionsEnum::ACTIVITY_LOGS_VIEW);
    $role = Role::create(['name' => 'synthetic archived membership', 'guard_name' => 'web']);
    $member = User::factory()->create();
    $member->assignRole($role);
    $member->delete();

    $response = actingAs($actor)->deleteJson(route($api ? 'api.v1.roles.destroy' : 'roles.destroy', $role));
    $api ? $response->assertNoContent() : $response->assertRedirectToRoute('roles');
    expect(Role::find($role->id))->toBeNull();
    expect($member->roles()->whereKey($role->id)->exists())->toBeFalse();

    reviewAccessAuditRows($actor, 'access_role_deleted')
        ->assertJsonCount(1, 'props.activityLogs.data')
        ->assertJsonPath('props.activityLogs.data.0.causer.id', $actor->id)
        ->assertJsonPath('props.activityLogs.data.0.subject_id', $role->id)
        ->assertJsonPath('props.activityLogs.data.0.access_context.members_removed', [$member->id]);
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
