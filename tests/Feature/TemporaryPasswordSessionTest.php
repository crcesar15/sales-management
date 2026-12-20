<?php

declare(strict_types=1);

use App\Enums\PermissionsEnum;
use App\Enums\RolesEnum;
use App\Models\User;
use App\Services\AccountAccessService;
use Illuminate\Auth\SessionGuard;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/** @return array{string, string} */
function temporaryPasswordRememberCookies(?string $name, ?string $value): array
{
    if ($name === null || $name === '' || $value === null || $value === '') {
        throw new RuntimeException('Expected the original remember cookie.');
    }

    return [$name, $value];
}

it('rejects old browser authentication and applies the replacement choice on fresh authentication', function (bool $requireChange, string $channel, bool $bound = false) {
    $generation = $bound ? (string) Str::uuid() : null;
    $target = User::factory()->create([
        'username' => 'temporary-session-target',
        'password' => 'SyntheticOldSession#36',
        'admin_password_generation' => $generation,
    ]);
    $target->assignRole(RolesEnum::SALESMAN);
    $target->givePermissionTo(PermissionsEnum::USERS_VIEW);
    if ($channel === 'api') {
        $target->givePermissionTo(PermissionsEnum::USERS_EDIT);
    }
    $admin = User::factory()->create(['password' => 'SyntheticEditorSession#36']);
    $admin->assignRole(RolesEnum::SALESMAN);
    $admin->givePermissionTo([PermissionsEnum::USERS_EDIT, PermissionsEnum::USERS_VIEW]);
    $cookieName = config('session.cookie');
    if (! is_string($cookieName) || $cookieName === '') {
        throw new RuntimeException('Expected a session cookie name.');
    }

    $targetLogin = $this->post(route('login.store'), [
        'username' => $target->username,
        'password' => 'SyntheticOldSession#36',
        'remember' => $channel === 'remember',
    ])->assertRedirect()->assertSessionHasNoErrors();
    $this->assertAuthenticatedAs($target);
    if ($bound) {
        $targetLogin->assertSessionHas(AccountAccessService::SESSION_KEY, $generation);
    } else {
        $targetLogin->assertSessionMissing(AccountAccessService::SESSION_KEY);
    }
    $targetCookie = $targetLogin->getCookie($cookieName);
    $targetCookieValue = $targetCookie?->getValue();
    if (! is_string($targetCookieValue) || $targetCookieValue === '') {
        throw new RuntimeException('Expected the first browser session cookie.');
    }
    $recallerName = null;
    $recallerValue = null;
    if ($channel === 'remember') {
        $guard = Auth::guard('web');
        if (! $guard instanceof SessionGuard) {
            throw new RuntimeException('Expected the web session guard.');
        }
        $recallerName = $guard->getRecallerName();
        $recallerValue = $targetLogin->getCookie($recallerName)?->getValue();
        if (! is_string($recallerValue) || $recallerValue === '') {
            throw new RuntimeException('Expected the original remember cookie.');
        }
    }
    Auth::forgetGuards();
    app('session.store')->flush();
    if ($channel === 'remember') {
        [$name, $value] = temporaryPasswordRememberCookies($recallerName, $recallerValue);
        $this->withCookie($cookieName, str_repeat('c', 40))->withCookie($name, $value)
            ->get(route('users'))->assertOk();
        $guard = Auth::guard('web');
        if (! $guard instanceof SessionGuard) {
            throw new RuntimeException('Expected the web session guard.');
        }
        expect($guard->viaRemember())->toBeTrue();
    } elseif ($channel === 'api') {
        $this->withCredentials()->withHeader('Origin', 'http://localhost')
            ->withCookie($cookieName, $targetCookieValue)->getJson('/api/user')
            ->assertOk()->assertJsonPath('id', $target->id);
    } else {
        $this->withCookie($cookieName, $targetCookieValue)->get(route('users'))->assertOk();
    }
    $this->assertAuthenticatedAs($target);

    Auth::forgetGuards();
    Auth::shouldUse('web');
    app('session.store')->flush();
    if ($recallerName !== null) {
        $this->withCookie($recallerName, '');
    }
    $this->withCookie($cookieName, str_repeat('a', 40));
    $adminLogin = $this->post(route('login.store'), [
        'username' => $admin->username,
        'password' => 'SyntheticEditorSession#36',
    ])->assertRedirect()->assertSessionHasNoErrors();
    $this->assertAuthenticatedAs($admin);
    $adminCookie = $adminLogin->getCookie($cookieName);
    $adminCookieValue = $adminCookie?->getValue();
    if (! is_string($adminCookieValue) || $adminCookieValue === '') {
        throw new RuntimeException('Expected the second browser session cookie.');
    }
    expect($adminCookieValue !== $targetCookieValue)->toBeTrue();
    Auth::forgetGuards();
    app('session.store')->flush();
    $this->withCookie($cookieName, $adminCookieValue)->get(route('users'))->assertOk();
    $this->assertAuthenticatedAs($admin);

    Auth::forgetGuards();
    app('session.store')->flush();
    $this->withCookie($cookieName, $adminCookieValue);
    $response = $this->put(route('users.update', $target), [
        'first_name' => $target->first_name,
        'last_name' => $target->last_name,
        'email' => $target->email,
        'username' => $target->username,
        'status' => 'active',
        'roles' => $target->roles->modelKeys(),
        'password' => 'SyntheticReplacementSession#36',
        'password_confirmation' => 'SyntheticReplacementSession#36',
        'require_password_change' => $requireChange,
    ]);
    $response->assertRedirect(route('users'))->assertSessionHasNoErrors();
    $target->refresh();
    expect(Hash::check('SyntheticReplacementSession#36', $target->getRawOriginal('password')))->toBeTrue()
        ->and(Hash::check('SyntheticOldSession#36', $target->getRawOriginal('password')))->toBeFalse();

    Auth::forgetGuards();
    app('session.store')->flush();
    if ($channel === 'remember') {
        [$name, $value] = temporaryPasswordRememberCookies($recallerName, $recallerValue);
        $this->withCookie($cookieName, str_repeat('d', 40))->withCookie($name, $value)
            ->get(route('users'))->assertRedirect(route('login'));
    } elseif ($channel === 'api') {
        $this->withCookie($cookieName, $targetCookieValue)->getJson('/api/user')->assertUnauthorized();
    } else {
        $this->withCookie($cookieName, $targetCookieValue)
            ->get(route('users'))->assertRedirect(route('login'));
    }
    $this->assertGuest('web');

    Auth::forgetGuards();
    Auth::shouldUse('web');
    app('session.store')->flush();
    if ($recallerName !== null) {
        $this->withCookie($recallerName, '');
    }
    $this->withCookie($cookieName, str_repeat('b', 40));
    $freshLogin = $this->post(route('login.store'), [
        'username' => $target->username,
        'password' => 'SyntheticReplacementSession#36',
    ])->assertRedirect()->assertSessionHasNoErrors();
    $this->assertAuthenticatedAs($target);
    $freshCookie = $freshLogin->getCookie($cookieName);
    $freshCookieValue = $freshCookie?->getValue();
    if (! is_string($freshCookieValue) || $freshCookieValue === '') {
        throw new RuntimeException('Expected the fresh browser session cookie.');
    }
    expect($freshCookieValue !== $targetCookieValue)->toBeTrue()
        ->and($freshCookieValue !== $adminCookieValue)->toBeTrue();
    Auth::forgetGuards();
    app('session.store')->flush();
    $response = $this->withCookie($cookieName, $freshCookieValue)->get(route('users'));
    if ($requireChange) {
        $response->assertRedirect(route('password.change-required.show'));
        if ($channel === 'api') {
            $originalName = $admin->first_name;
            Auth::forgetGuards();
            app('session.store')->flush();
            $this->withCookie($cookieName, $freshCookieValue)
                ->putJson(route('api.v1.users.update', $admin), [
                    'first_name' => 'SyntheticBlockedSessionMutation',
                    'last_name' => $admin->last_name,
                    'email' => $admin->email,
                    'username' => $admin->username,
                    'status' => 'active',
                ])->assertForbidden()->assertJsonPath('code', 'password_change_required');
            $admin->refresh();
            expect($admin->first_name)->toBe($originalName);
        }
    } else {
        $response->assertOk();
        if ($channel === 'api') {
            Auth::forgetGuards();
            app('session.store')->flush();
            $this->withCookie($cookieName, $freshCookieValue)
                ->getJson('/api/user')->assertOk()->assertJsonPath('id', $target->id);
        }
    }
})->with([
    'web unchecked' => [false, 'web'],
    'web checked' => [true, 'web'],
    'remembered unchecked' => [false, 'remember'],
    'remembered checked' => [true, 'remember'],
    'session-backed API unchecked' => [false, 'api'],
    'session-backed API checked' => [true, 'api'],
    'bound web unchecked' => [false, 'web', true],
    'bound web checked' => [true, 'web', true],
    'bound session-backed API unchecked' => [false, 'api', true],
    'bound session-backed API checked' => [true, 'api', true],
]);
