<?php

declare(strict_types=1);

use App\Enums\PermissionsEnum;
use App\Enums\RolesEnum;
use App\Models\User;
use Illuminate\Auth\Passwords\PasswordBroker;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\ViewErrorBag;

it('makes an email recovery credential definitive without changing identity or activation', function (string $status) {
    $user = User::factory()->create(['status' => $status, 'password' => 'SyntheticRecoveryOld#36']);
    $user->assignRole(RolesEnum::SALESMAN);
    DB::table('users')->where('id', $user->id)->update(['must_change_password' => true]);
    $username = $user->username;
    $broker = Password::broker();
    if (! $broker instanceof PasswordBroker) {
        throw new RuntimeException('Expected the configured Laravel password broker.');
    }
    $token = $broker->createToken($user);
    expect($broker->tokenExists($user, $token))->toBeTrue();

    $this->post(route('password.reset.update'), [
        'token' => $token,
        'email' => $user->email,
        'password' => 'SyntheticRecoveryNew#36',
        'password_confirmation' => 'SyntheticRecoveryNew#36',
    ])->assertRedirect()->assertSessionHasNoErrors();

    $user->refresh();
    expect(Hash::check('SyntheticRecoveryNew#36', $user->getRawOriginal('password')))->toBeTrue()
        ->and(Hash::check('SyntheticRecoveryOld#36', $user->getRawOriginal('password')))->toBeFalse()
        ->and((bool) $user->getAttribute('must_change_password'))->toBeFalse()
        ->and($user->username)->toBe($username)
        ->and($user->status)->toBe($status);
    if ($status === 'active') {
        $this->withoutVite();
        $this->post(route('logout'))->assertRedirect();
        $this->post(route('login.store'), [
            'username' => $username,
            'password' => 'SyntheticRecoveryNew#36',
        ])->assertRedirect()->assertSessionHasNoErrors();
        $this->assertAuthenticatedAs($user);
        $this->get(route('home'))->assertOk();
    }
})->with(['active', 'inactive']);

it('does not grant operational access to an inactive account after verified recovery', function () {
    $user = User::factory()->create(['status' => 'inactive', 'password' => 'SyntheticInactiveOld#36']);
    $user->assignRole(RolesEnum::SALESMAN);
    $user->givePermissionTo(PermissionsEnum::USERS_VIEW);
    DB::table('users')->where('id', $user->id)->update(['must_change_password' => true]);
    $broker = Password::broker();
    if (! $broker instanceof PasswordBroker) {
        throw new RuntimeException('Expected the configured Laravel password broker.');
    }
    $token = $broker->createToken($user);
    expect($broker->tokenExists($user, $token))->toBeTrue();
    $this->post(route('password.reset.update'), [
        'token' => $token,
        'email' => $user->email,
        'password' => 'SyntheticInactiveNew#36',
        'password_confirmation' => 'SyntheticInactiveNew#36',
    ])->assertRedirect()->assertSessionHasNoErrors();
    $user->refresh();
    expect(Hash::check('SyntheticInactiveNew#36', $user->getRawOriginal('password')))->toBeTrue()
        ->and((bool) $user->getAttribute('must_change_password'))->toBeFalse()
        ->and($user->status)->toBe('inactive');

    // The separate #35 eligibility boundary decides how the inactive session is rejected.
    $response = $this->getJson(route('users'));
    if ($response->isRedirection()) {
        $response->assertRedirect(route('login'));
    } else {
        expect(in_array($response->getStatusCode(), [401, 403], true))->toBeTrue();
    }
});

it('does not alter a pending credential when recovery fails', function () {
    $user = User::factory()->create(['password' => 'SyntheticRecoveryOld#36']);
    $user->assignRole(RolesEnum::SALESMAN);
    DB::table('users')->where('id', $user->id)->update(['must_change_password' => true]);
    $hash = $user->getRawOriginal('password');
    $response = $this->from(route('password.reset', ['token' => 'synthetic-invalid']))
        ->post(route('password.reset.update'), [
            'token' => 'synthetic-invalid',
            'email' => $user->email,
            'password' => 'SyntheticRecoveryNew#36',
            'password_confirmation' => 'SyntheticRecoveryNew#36',
        ])->assertSessionHasErrors('email');
    $errors = session('errors');
    if (! $errors instanceof ViewErrorBag) {
        throw new RuntimeException('Expected validation errors in the session.');
    }
    $payload = json_encode([
        $response->headers->all(),
        $response->getContent(),
        session('_old_input', []),
        $errors->getBag('default')->getMessages(),
    ], JSON_THROW_ON_ERROR);
    foreach (['SyntheticRecoveryOld#36', 'SyntheticRecoveryNew#36', $hash] as $secret) {
        if (! is_string($secret) || $secret === '') {
            throw new RuntimeException('Expected a nonempty synthetic credential.');
        }
        expect(str_contains($payload, $secret))->toBeFalse();
    }
    $user->refresh();
    expect($user->getRawOriginal('password') === $hash)->toBeTrue()
        ->and((bool) $user->getAttribute('must_change_password'))->toBeTrue();
});

it('does not flash recovery credentials on rejected password validation', function () {
    $user = User::factory()->create(['password' => 'SyntheticValidationOld#36']);
    $user->assignRole(RolesEnum::SALESMAN);
    DB::table('users')->where('id', $user->id)->update(['must_change_password' => true]);
    $hash = $user->getRawOriginal('password');
    $broker = Password::broker();
    if (! $broker instanceof PasswordBroker) {
        throw new RuntimeException('Expected the configured Laravel password broker.');
    }
    $token = $broker->createToken($user);
    expect($broker->tokenExists($user, $token))->toBeTrue();
    $response = $this->from(route('password.reset', ['token' => $token]))
        ->post(route('password.reset.update'), [
            'token' => $token,
            'email' => $user->email,
            'password' => 'SyntheticValidationNew#36',
            'password_confirmation' => 'SyntheticValidationMismatch#36',
        ])->assertSessionHasErrors('password');
    $errors = session('errors');
    if (! $errors instanceof ViewErrorBag) {
        throw new RuntimeException('Expected validation errors in the session.');
    }
    // The existing recovery redirect can reflect the token-bearing reset URL.
    $flashed = json_encode([session('_old_input', []), $errors->getBag('default')->getMessages()], JSON_THROW_ON_ERROR);
    expect(str_contains($flashed, $token))->toBeFalse();
    $payload = json_encode([$response->headers->all(), $response->getContent(), $flashed], JSON_THROW_ON_ERROR);
    foreach ([$hash, 'SyntheticValidationOld#36', 'SyntheticValidationNew#36', 'SyntheticValidationMismatch#36'] as $secret) {
        if (! is_string($secret) || $secret === '') {
            throw new RuntimeException('Expected a nonempty synthetic credential.');
        }
        expect(str_contains($payload, $secret))->toBeFalse();
    }
    $user->refresh();
    expect($user->getRawOriginal('password') === $hash)->toBeTrue()
        ->and((bool) $user->getAttribute('must_change_password'))->toBeTrue();
});

it('does not restore or alter an archived account when it requests recovery', function () {
    Notification::fake();
    $user = User::factory()->create(['status' => 'inactive', 'password' => 'SyntheticArchived#36']);
    $user->assignRole(RolesEnum::SALESMAN);
    DB::table('users')->where('id', $user->id)->update(['must_change_password' => true]);
    $hash = $user->getRawOriginal('password');
    $username = $user->username;
    $user->delete();

    $this->from(route('password.reset.request'))
        ->post(route('password.email'), ['email' => $user->email])
        ->assertSessionHasErrors('email');

    Notification::assertNothingSent();
    $archived = User::withTrashed()->findOrFail($user->id);
    expect($archived->trashed())->toBeTrue()
        ->and($archived->status)->toBe('inactive')
        ->and($archived->username)->toBe($username)
        ->and($archived->getRawOriginal('password') === $hash)->toBeTrue()
        ->and((bool) $archived->getAttribute('must_change_password'))->toBeTrue();
});
