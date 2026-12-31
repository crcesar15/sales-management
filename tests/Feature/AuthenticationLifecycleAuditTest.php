<?php

declare(strict_types=1);

use App\Enums\PermissionsEnum;
use App\Enums\RolesEnum;
use App\Http\Middleware\HandleInertiaRequests;
use App\Models\User;
use Illuminate\Auth\Passwords\PasswordBroker;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Password;
use Illuminate\Testing\TestResponse;
use Spatie\Activitylog\Models\Activity;

use function Pest\Laravel\actingAs;

/** @return TestResponse<Illuminate\Http\Response> */
function authenticationAuditRows(string $event): TestResponse
{
    $auditor = User::factory()->create();
    $auditor->givePermissionTo(PermissionsEnum::ACTIVITY_LOGS_VIEW);

    return actingAs($auditor)->get(route('activity-logs', ['filter' => $event]), [
        'X-Inertia' => 'true',
        'X-Inertia-Version' => (string) app(HandleInertiaRequests::class)->version(request()),
    ])->assertOk();
}

/**
 * @param  TestResponse<Illuminate\Http\Response>  $response
 * @param  list<string>  $secrets
 */
function expectAuthenticationAuditSecretFree(Activity $activity, TestResponse $response, array $secrets): void
{
    $stored = json_encode([$activity->description, $activity->properties], JSON_THROW_ON_ERROR);
    $projected = $response->getContent();
    expect($projected)->toBeString();
    foreach ($secrets as $secret) {
        expect($stored)->not->toContain($secret);
        expect($projected)->not->toContain($secret);
    }
}

it('audits successful login and explicit logout exactly once and preserves session outcomes', function () {
    $password = 'SyntheticSessionPassword66';
    $user = User::factory()->create(['password' => $password]);
    $user->assignRole(RolesEnum::SALESMAN);
    $this->withServerVariables(['REMOTE_ADDR' => '192.0.2.42'])
        ->post(route('login.store'), ['username' => $user->username, 'password' => $password, 'remember' => true])
        ->assertRedirect()->assertSessionHasNoErrors();
    $this->assertAuthenticatedAs($user);
    $this->withServerVariables(['REMOTE_ADDR' => '192.0.2.43'])->post(route('logout'))->assertRedirect();
    $this->assertGuest('web');

    foreach (['login_succeeded' => '192.0.2.42', 'logged_out' => '192.0.2.43'] as $event => $ip) {
        $stored = Activity::query()->where('log_name', 'auth')->where('event', $event)->sole();
        expect($stored->causer_id)->toBe($user->id)->and($stored->subject_id)->toBe($user->id);
        expect($stored->properties?->get('client_ip'))->toBe($ip);
        $response = authenticationAuditRows($event)->assertJsonCount(1, 'props.activityLogs.data')
            ->assertJsonPath('props.activityLogs.data.0.causer.id', $user->id)
            ->assertJsonPath('props.activityLogs.data.0.access_actor', 'verified')
            ->assertJsonPath('props.activityLogs.data.0.access_context.client_ip', $ip);
        expectAuthenticationAuditSecretFree($stored, $response, [$password, (string) $user->password, (string) $user->getRememberToken()]);
    }
});

it('records failed login only as an unverified attempt using the trusted request IP', function (bool $existing, string $peer, ?string $forwarded, string $ip) {
    $user = User::factory()->create(['username' => 'synthetic-known66']);
    $username = $existing ? $user->username : 'synthetic-absent66';
    $password = 'SyntheticFailedPassword66';
    config(['trustedproxy.proxies' => ['192.0.2.66']]);
    $this->withServerVariables(['REMOTE_ADDR' => $peer])
        ->postJson(route('login.store'), ['username' => $username, 'password' => $password, 'token' => 'SyntheticUnusedToken66'],
            $forwarded === null ? [] : ['X-Forwarded-For' => $forwarded])
        ->assertUnprocessable()->assertJsonValidationErrors('username');
    $this->assertGuest('web');

    $stored = Activity::query()->where('log_name', 'auth')->where('event', 'login_failed')->sole();
    expect($stored->causer_id)->toBeNull()->and($stored->subject_id)->toBeNull();
    expect($stored->properties?->get('attempted_identifier'))->toBe($username)
        ->and($stored->properties?->get('client_ip'))->toBe($ip);
    $response = authenticationAuditRows('login_failed')->assertJsonCount(1, 'props.activityLogs.data')
        ->assertJsonPath('props.activityLogs.data.0.causer', null)
        ->assertJsonPath('props.activityLogs.data.0.access_actor', 'unverified_attempt')
        ->assertJsonPath('props.activityLogs.data.0.access_context.attempted_identifier', $username)
        ->assertJsonPath('props.activityLogs.data.0.access_context.client_ip', $ip);
    expectAuthenticationAuditSecretFree($stored, $response, [$password, (string) $user->password, 'SyntheticUnusedToken66']);
})->with([
    'existing identifier, direct' => [true, '192.0.2.44', null, '192.0.2.44'],
    'unknown identifier, trusted proxy' => [false, '192.0.2.66', '198.51.100.22', '198.51.100.22'],
    'existing identifier, untrusted peer' => [true, '192.0.2.44', '198.51.100.22', '192.0.2.44'],
]);

it('does not persist a submitted password repeated in the identifier field', function () {
    $value = 'synthetic-credential66';
    $this->postJson(route('login.store'), ['username' => $value, 'password' => $value])->assertUnprocessable();
    $this->assertGuest('web');
    $stored = Activity::query()->where('log_name', 'auth')->where('event', 'login_failed')->sole();
    expectAuthenticationAuditSecretFree($stored, authenticationAuditRows('login_failed'), [$value]);
});

it('projects the canonical password event with an IP and truthful attribution', function (string $source) {
    $old = 'SyntheticPriorPassword66';
    $replacement = 'SyntheticReplacementPassword66';
    $user = User::factory()->create(['password' => $old]);
    $user->assignRole(RolesEnum::SALESMAN);
    $actor = null;
    $secrets = [$old, $replacement, (string) $user->password];
    $this->withServerVariables(['REMOTE_ADDR' => '192.0.2.55']);
    if ($source === 'email_recovery') {
        $broker = Password::broker();
        expect($broker)->toBeInstanceOf(PasswordBroker::class);
        assert($broker instanceof PasswordBroker);
        $token = $broker->createToken($user);
        $secrets[] = $token;
        $this->post(route('password.reset.update'), [
            'email' => $user->email, 'token' => $token, 'password' => $replacement, 'password_confirmation' => $replacement,
        ])->assertRedirect()->assertSessionHasNoErrors();
        $this->assertAuthenticatedAs($user);
        expect(Activity::query()->where('event', 'login_succeeded')->exists())->toBeFalse();
    } elseif ($source === 'own_change') {
        $actor = $user;
        $user->forceFill(['must_change_password' => true])->save();
        actingAs($user)->patch(route('password.change-required.update'), [
            'current_password' => $old, 'password' => $replacement, 'password_confirmation' => $replacement,
        ])->assertRedirect()->assertSessionHasNoErrors();
    } else {
        $actor = User::factory()->create();
        $actor->givePermissionTo(PermissionsEnum::USERS_EDIT);
        actingAs($actor)->putJson(route('api.v1.users.update', $user), [
            'first_name' => $user->first_name, 'last_name' => $user->last_name, 'email' => $user->email,
            'username' => $user->username, 'status' => 'active', 'password' => $replacement, 'password_confirmation' => $replacement,
        ])->assertOk();
    }
    expect(Hash::check($replacement, $user->refresh()->password))->toBeTrue();
    $secrets[] = (string) $user->password;
    $stored = Activity::query()->where('log_name', 'auth')->where('event', 'password_changed')->sole();
    expect($stored->subject_id)->toBe($user->id)->and($stored->causer_id)->toBe($actor?->id);
    expect($stored->properties?->get('source'))->toBe($source)->and($stored->properties?->get('client_ip'))->toBe('192.0.2.55');
    $response = authenticationAuditRows('password_changed')->assertJsonCount(1, 'props.activityLogs.data')
        ->assertJsonPath('props.activityLogs.data.0.id', $stored->id)
        ->assertJsonPath('props.activityLogs.data.0.access_actor', $actor === null ? 'unavailable' : 'verified')
        ->assertJsonPath('props.activityLogs.data.0.access_context.client_ip', '192.0.2.55')
        ->assertJsonPath('props.activityLogs.data.0.access_context.source', $source);
    expectAuthenticationAuditSecretFree($stored, $response, $secrets);
})->with(['email_recovery', 'own_change', 'admin_replacement']);
