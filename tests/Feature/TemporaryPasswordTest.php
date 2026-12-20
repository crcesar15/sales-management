<?php

declare(strict_types=1);

use App\Enums\PermissionsEnum;
use App\Enums\RolesEnum;
use App\Models\Store;
use App\Models\User;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ViewErrorBag;
use Spatie\Activitylog\Models\Activity;
use Spatie\Permission\Models\Role;

function temporaryPasswordEditor(): User
{
    $editor = User::factory()->create();
    $editor->assignRole(RolesEnum::SALESMAN);
    $editor->givePermissionTo(PermissionsEnum::USERS_EDIT);

    return $editor;
}

function temporaryPasswordTarget(bool $pending = true, string $username = 'temporary-target'): User
{
    $target = User::factory()->create([
        'password' => 'SyntheticCurrent#36',
        'username' => $username,
    ]);
    $target->assignRole(RolesEnum::SALESMAN);
    DB::table('users')->where('id', $target->id)->update(['must_change_password' => $pending]);

    $fresh = $target->fresh();
    if ($fresh === null) {
        throw new RuntimeException('Expected the synthetic target to exist.');
    }

    return $fresh;
}

/** @return array<string, mixed> */
function temporaryPasswordEditPayload(User $target): array
{
    return [
        'first_name' => $target->first_name,
        'last_name' => $target->last_name,
        'email' => $target->email,
        'username' => $target->username,
        'status' => 'active',
        'roles' => $target->roles->modelKeys(),
    ];
}

it('creates a temporary administrative credential and directs its first login to the own change flow', function (string $channel) {
    $admin = User::factory()->create();
    $admin->assignRole(RolesEnum::SALESMAN);
    $admin->givePermissionTo(PermissionsEnum::USERS_CREATE);
    $role = Role::query()->where('name', RolesEnum::SALESMAN->value)->firstOrFail();
    $password = 'SyntheticInitial#36';
    $data = [
        'first_name' => 'Synthetic',
        'last_name' => 'Employee',
        'email' => 'temporary-create@example.test',
        'username' => 'temporary-create',
        'status' => 'active',
        'password' => $password,
        'password_confirmation' => $password,
        'roles' => [$role->id],
        'require_password_change' => false,
    ];
    $this->actingAs($admin);
    $response = $channel === 'web'
        ? $this->post(route('users.store'), $data)
        : $this->postJson(route('api.v1.users.store'), $data);
    if ($channel === 'web') {
        $response->assertRedirect(route('users'))->assertSessionHasNoErrors();
    } else {
        $response->assertCreated()->assertJsonStructure(['data' => ['id']]);
    }
    $created = User::query()->where('username', $data['username'])->firstOrFail();
    expect(Hash::check($password, $created->getRawOriginal('password')))->toBeTrue()
        ->and((bool) $created->getAttribute('must_change_password'))->toBeTrue();

    Auth::shouldUse('web');
    $this->post(route('logout'))->assertRedirect();
    $this->post(route('login.store'), ['username' => $data['username'], 'password' => $password])->assertRedirect();
    $this->assertAuthenticatedAs($created);
    $this->get(route('home'))->assertRedirect(route('password.change-required.show'));
})->with(['web', 'api']);

it('applies the choice only to a valid administrative replacement', function (string $channel, bool $initial, ?bool $option, bool $expected) {
    $editor = temporaryPasswordEditor();
    $target = temporaryPasswordTarget($initial);
    $data = temporaryPasswordEditPayload($target) + [
        'password' => 'SyntheticReplacement#36',
        'password_confirmation' => 'SyntheticReplacement#36',
    ];
    if ($option !== null) {
        $data['require_password_change'] = $option;
    }
    $this->actingAs($editor);
    $response = $channel === 'web'
        ? $this->put(route('users.update', $target), $data)
        : $this->putJson(route('api.v1.users.update', $target), $data);
    if ($channel === 'web') {
        $response->assertRedirect(route('users'))->assertSessionHasNoErrors();
    } else {
        $response->assertOk()->assertJsonStructure(['data' => ['id']]);
    }
    $target->refresh();
    expect(Hash::check('SyntheticReplacement#36', $target->getRawOriginal('password')))->toBeTrue()
        ->and(Hash::check('SyntheticCurrent#36', $target->getRawOriginal('password')))->toBeFalse()
        ->and((bool) $target->getAttribute('must_change_password'))->toBe($expected);
})->with([
    'web checked' => ['web', false, true, true],
    'web checked already pending' => ['web', true, true, true],
    'web unchecked already pending' => ['web', true, false, false],
    'api checked' => ['api', false, true, true],
    'api checked already pending' => ['api', true, true, true],
    'api unchecked already pending' => ['api', true, false, false],
    'api omitted already pending' => ['api', true, null, false],
]);

it('preserves credential and pending state for an edit without a password', function (string $channel, bool $pending, string $form) {
    $editor = temporaryPasswordEditor();
    $target = temporaryPasswordTarget($pending);
    $hash = $target->getRawOriginal('password');
    $lastId = Activity::query()->max('id') ?? 0;
    $data = temporaryPasswordEditPayload($target) + ['require_password_change' => ! $pending];
    $data['first_name'] = 'UpdatedSyntheticEmployee';
    if ($form === 'blank') {
        $data['password'] = '';
        $data['password_confirmation'] = '';
    }
    $this->actingAs($editor);
    $response = $channel === 'web'
        ? $this->put(route('users.update', $target), $data)
        : $this->putJson(route('api.v1.users.update', $target), $data);
    if ($channel === 'web') {
        $response->assertRedirect(route('users'))->assertSessionHasNoErrors();
    } else {
        $response->assertOk();
    }
    $target->refresh();
    expect($target->getRawOriginal('password') === $hash)->toBeTrue()
        ->and($target->first_name)->toBe('UpdatedSyntheticEmployee')
        ->and((bool) $target->getAttribute('must_change_password'))->toBe($pending)
        ->and(Activity::query()->where('id', '>', $lastId)->where('log_name', 'auth')->where('event', 'password_changed')->count())->toBe(0);
})->with([
    ['web', true, 'omitted'],
    ['web', false, 'blank'],
    ['api', true, 'blank'],
    ['api', false, 'omitted'],
]);

it('rejects an unauthorized or invalid administrative replacement without changing credential state', function (string $channel, string $failure) {
    $editor = $failure === 'forbidden' ? User::factory()->create() : temporaryPasswordEditor();
    $target = temporaryPasswordTarget();
    $hash = $target->getRawOriginal('password');
    $data = temporaryPasswordEditPayload($target) + [
        'password' => $failure === 'password' ? 'short' : 'SyntheticReplacement#36',
        'password_confirmation' => $failure === 'password' ? 'short' : 'SyntheticReplacement#36',
        'require_password_change' => $failure === 'option' ? 'invalid' : true,
    ];
    $route = $channel === 'web' ? 'users.update' : 'api.v1.users.update';
    $this->actingAs($editor);
    $response = $channel === 'web' && $failure !== 'forbidden'
        ? $this->from(route('users.edit', $target))->put(route($route, $target), $data)
        : $this->putJson(route($route, $target), $data);
    if ($failure === 'forbidden') {
        $response->assertForbidden();
    } elseif ($channel === 'web') {
        $response->assertRedirect(route('users.edit', $target))
            ->assertSessionHasErrors($failure === 'option' ? 'require_password_change' : 'password');
    } else {
        $response->assertUnprocessable()->assertJsonValidationErrors($failure === 'option' ? 'require_password_change' : 'password');
    }
    $target->refresh();
    expect($target->getRawOriginal('password') === $hash)->toBeTrue()
        ->and((bool) $target->getAttribute('must_change_password'))->toBeTrue();
})->with([
    ['web', 'forbidden'],
    ['web', 'password'],
    ['web', 'option'],
    ['api', 'forbidden'],
    ['api', 'password'],
    ['api', 'option'],
]);

it('restricts a fresh pending login until the account holder chooses a definitive password', function () {
    $this->withoutVite();
    $target = temporaryPasswordTarget();
    $this->post(route('login.store'), [
        'username' => $target->username,
        'password' => 'SyntheticCurrent#36',
    ])->assertRedirect()->assertSessionHasNoErrors();
    $this->assertAuthenticatedAs($target);
    $this->get(route('users'))->assertRedirect(route('password.change-required.show'));
    $this->get(route('password.change-required.show'))->assertOk();
    $this->patch(route('password.change-required.update'), [
        'current_password' => 'SyntheticCurrent#36',
        'password' => 'SyntheticFreshFinal#36',
        'password_confirmation' => 'SyntheticFreshFinal#36',
    ])->assertRedirect(route('home'))->assertSessionHasNoErrors();
    $target->refresh();
    expect(Hash::check('SyntheticFreshFinal#36', $target->getRawOriginal('password')))->toBeTrue()
        ->and(Hash::check('SyntheticCurrent#36', $target->getRawOriginal('password')))->toBeFalse()
        ->and((bool) $target->getAttribute('must_change_password'))->toBeFalse();
    $this->post(route('logout'))->assertRedirect();
    $this->assertGuest();
    $this->post(route('login.store'), [
        'username' => $target->username,
        'password' => 'SyntheticFreshFinal#36',
    ])->assertRedirect()->assertSessionHasNoErrors();
    $this->assertAuthenticatedAs($target);
    $this->get(route('home'))->assertOk();
    $this->getJson(route('api.v1.users'))->assertForbidden();
});

it('blocks pending protected web and API work and allows sign out', function () {
    $target = temporaryPasswordTarget();
    $protected = User::factory()->create(['first_name' => 'SyntheticProtectedRecord36']);
    $target->givePermissionTo(PermissionsEnum::USERS_VIEW);
    $hash = $target->getRawOriginal('password');
    $locale = $target->getRawOriginal('locale');
    $this->actingAs($target);
    $responses = [
        $this->get(route('users'))->assertRedirect(route('password.change-required.show')),
        $this->get(route('users'), ['X-Inertia' => 'true'])->assertRedirect(route('password.change-required.show')),
        $this->getJson('/api/user')->assertForbidden()->assertJsonPath('code', 'password_change_required'),
        $this->getJson(route('api.v1.users'))->assertForbidden()->assertJsonPath('code', 'password_change_required'),
        $this->patchJson(route('user-preferences.update'), ['locale' => 'en'])->assertRedirect(route('password.change-required.show')),
    ];
    foreach ($responses as $response) {
        $content = $response->getContent();
        if (! is_string($content)) {
            throw new RuntimeException('Expected a response body for the protected-data check.');
        }
        $payload = json_encode([$response->headers->all(), $content], JSON_THROW_ON_ERROR);
        expect(str_contains($payload, $protected->first_name))->toBeFalse()
            ->and(str_contains($payload, $protected->email))->toBeFalse();
    }
    Auth::shouldUse('web');
    $this->post(route('logout'))->assertRedirect();
    $this->assertGuest();
    $target->refresh();
    expect($target->getRawOriginal('password') === $hash)->toBeTrue()
        ->and((bool) $target->getAttribute('must_change_password'))->toBeTrue()
        ->and($target->getRawOriginal('locale'))->toBe($locale);
});

it('rejects an invalid own change without altering the credential or pending flag', function (string $current, string $replacement, string $confirmation, string $field) {
    $target = temporaryPasswordTarget();
    $hash = $target->getRawOriginal('password');
    $response = $this->actingAs($target)->from(route('password.change-required.show'))
        ->patch(route('password.change-required.update'), [
            'current_password' => $current,
            'password' => $replacement,
            'password_confirmation' => $confirmation,
        ])->assertSessionHasErrors($field);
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
    foreach ([$current, $replacement, $confirmation, $hash] as $secret) {
        if (! is_string($secret) || $secret === '') {
            throw new RuntimeException('Expected a nonempty synthetic credential.');
        }
        expect(str_contains($payload, $secret))->toBeFalse();
    }
    $target->refresh();
    expect($target->getRawOriginal('password') === $hash)->toBeTrue()
        ->and((bool) $target->getAttribute('must_change_password'))->toBeTrue();
})->with([
    ['IncorrectCurrent#36', 'SyntheticNew#36', 'SyntheticNew#36', 'current_password'],
    ['SyntheticCurrent#36', 'SyntheticCurrent#36', 'SyntheticCurrent#36', 'password'],
    ['SyntheticCurrent#36', 'SyntheticNew#36', 'MismatchNew#36', 'password'],
]);

it('rejects an attempt to direct the own change at a different account', function () {
    $target = temporaryPasswordTarget();
    $other = temporaryPasswordTarget(username: 'temporary-other');
    $targetHash = $target->getRawOriginal('password');
    $otherHash = $other->getRawOriginal('password');
    $ownRoute = Route::getRoutes()->getByName('password.change-required.update');
    if ($ownRoute === null) {
        throw new RuntimeException('Expected the named own-password mutation route.');
    }
    expect($ownRoute->parameterNames())->toBeEmpty();
    $this->actingAs($target)->from(route('password.change-required.show'))
        ->patch(route('password.change-required.update'), [
            'user_id' => $other->id,
            'current_password' => 'SyntheticCurrent#36',
            'password' => 'SyntheticTargetAttempt#36',
            'password_confirmation' => 'SyntheticTargetAttempt#36',
        ])->assertSessionHasErrors();
    $target->refresh();
    $other->refresh();
    expect($target->getRawOriginal('password') === $targetHash)->toBeTrue()
        ->and((bool) $target->getAttribute('must_change_password'))->toBeTrue()
        ->and($other->getRawOriginal('password') === $otherHash)->toBeTrue()
        ->and((bool) $other->getAttribute('must_change_password'))->toBeTrue();
});

it('allows the authenticated pending user to finish their own change without adding authority', function () {
    $target = temporaryPasswordTarget();
    $other = temporaryPasswordTarget(false, 'temporary-other');
    $otherHash = $other->getRawOriginal('password');
    $roles = $target->roles->modelKeys();
    $this->actingAs($target)->get(route('password.change-required.show'))->assertOk();
    $this->patch(route('password.change-required.update'), [
        'current_password' => 'SyntheticCurrent#36',
        'password' => 'SyntheticFinal#36',
        'password_confirmation' => 'SyntheticFinal#36',
    ])->assertRedirect(route('home'))->assertSessionHasNoErrors();
    $target->refresh();
    $other->refresh();
    expect(Hash::check('SyntheticFinal#36', $target->getRawOriginal('password')))->toBeTrue()
        ->and(Hash::check('SyntheticCurrent#36', $target->getRawOriginal('password')))->toBeFalse()
        ->and((bool) $target->getAttribute('must_change_password'))->toBeFalse()
        ->and($target->roles->modelKeys())->toBe($roles)
        ->and($other->getRawOriginal('password') === $otherHash)->toBeTrue();
    $this->getJson('/api/user')->assertOk()->assertJsonPath('id', $target->id);
    $this->getJson(route('api.v1.users'))->assertForbidden();
    Auth::shouldUse('web');
    $this->post(route('logout'))->assertRedirect();
    $this->from(route('login'))->post(route('login.store'), [
        'username' => $target->username,
        'password' => 'SyntheticCurrent#36',
    ])->assertSessionHasErrors('username');
    $this->assertGuest();
    $this->post(route('login.store'), [
        'username' => $target->username,
        'password' => 'SyntheticFinal#36',
    ])->assertRedirect();
    $this->assertAuthenticatedAs($target);
});

it('preserves assigned-store scope after the account holder completes the mandatory change', function () {
    $this->withoutVite();
    $target = temporaryPasswordTarget();
    $assigned = Store::factory()->create(['status' => 'active']);
    $unassigned = Store::factory()->create(['status' => 'active']);
    $target->stores()->attach($assigned);
    $target->givePermissionTo(PermissionsEnum::STOCK_ALERTS_VIEW);
    $roles = $target->roles->modelKeys();
    expect($target->can(PermissionsEnum::STOCK_ALERTS_VIEW->value))->toBeTrue()
        ->and($target->stores()->whereKey($assigned->id)->exists())->toBeTrue()
        ->and($target->stores()->whereKey($unassigned->id)->exists())->toBeFalse();

    $this->actingAs($target)->patch(route('password.change-required.update'), [
        'current_password' => 'SyntheticCurrent#36',
        'password' => 'SyntheticScopedFinal#36',
        'password_confirmation' => 'SyntheticScopedFinal#36',
    ])->assertRedirect(route('home'))->assertSessionHasNoErrors();
    $target->refresh();
    expect(Hash::check('SyntheticScopedFinal#36', $target->getRawOriginal('password')))->toBeTrue()
        ->and((bool) $target->getAttribute('must_change_password'))->toBeFalse()
        ->and($target->roles->modelKeys())->toBe($roles)
        ->and($target->can(PermissionsEnum::STOCK_ALERTS_VIEW->value))->toBeTrue()
        ->and($target->stores()->whereKey($assigned->id)->exists())->toBeTrue()
        ->and($target->stores()->whereKey($unassigned->id)->exists())->toBeFalse();
    $this->get(route('inventory.alerts', ['store_id' => $assigned->id]))
        ->assertOk()
        ->assertInertia(fn ($page) => $page->where('filters.store_id', $assigned->id));
    $this->getJson(route('inventory.alerts', ['store_id' => $unassigned->id]))->assertForbidden();
});

it('blocks a pending bearer credential on API reads and mutations without revoking it', function () {
    $target = User::factory()->create();
    $target->assignRole(RolesEnum::SALESMAN);
    $target->givePermissionTo(PermissionsEnum::USERS_EDIT);
    $token = $target->createToken('synthetic-test')->plainTextToken;
    $this->withToken($token)->getJson('/api/user')->assertOk()->assertJsonPath('id', $target->id);
    expect($target->tokens()->count())->toBe(1);
    DB::table('users')->where('id', $target->id)->update(['must_change_password' => true]);
    Auth::forgetGuards();
    $other = temporaryPasswordTarget(false);
    $originalName = $other->first_name;
    $payload = temporaryPasswordEditPayload($other);
    $payload['first_name'] = 'BlockedChange';

    $this->withToken($token)->getJson('/api/user')
        ->assertForbidden()->assertJsonPath('code', 'password_change_required');
    $this->withToken($token)->getJson(route('api.v1.users'))
        ->assertForbidden()->assertJsonPath('code', 'password_change_required');
    $this->withToken($token)->putJson(route('api.v1.users.update', $other), $payload)
        ->assertForbidden()->assertJsonPath('code', 'password_change_required');
    expect($other->fresh()?->first_name)->toBe($originalName)
        ->and($target->tokens()->count())->toBe(1);
});

it('preserves the same bearer credential through administrative replacement while enforcing account access', function (bool $requireChange) {
    $editor = temporaryPasswordEditor();
    $target = temporaryPasswordTarget(false);
    $token = $target->createToken('synthetic-temporary-password');
    $bearer = ['Authorization' => 'Bearer ' . $token->plainTextToken];
    $password = 'SyntheticBearerReplacement#36';
    $statusRoute = route('api.v1.users.update-status', $target);

    $this->getJson('/api/user', $bearer)->assertOk()->assertJsonPath('id', $target->id);
    Auth::forgetGuards();
    $this->actingAs($editor, 'web')->putJson(route('api.v1.users.update', $target), temporaryPasswordEditPayload($target) + [
        'password' => $password,
        'password_confirmation' => $password,
        'require_password_change' => $requireChange,
    ])->assertOk()->assertJsonPath('data.id', $target->id);
    $target->refresh();
    expect(Hash::check($password, $target->getRawOriginal('password')))->toBeTrue()
        ->and((bool) $target->getAttribute('must_change_password'))->toBe($requireChange)
        ->and($target->tokens()->sole()->getKey())->toBe($token->accessToken->getKey());

    Auth::forgetGuards();
    $response = $this->getJson('/api/user', $bearer);
    if ($requireChange) {
        $response->assertForbidden()->assertJsonPath('code', 'password_change_required');
    } else {
        $response->assertOk()->assertJsonPath('id', $target->id);
    }

    Auth::forgetGuards();
    $this->actingAs($editor, 'web')->patchJson($statusRoute, ['status' => 'inactive'])
        ->assertOk()->assertJsonPath('data.status', 'inactive');
    Auth::forgetGuards();
    $this->getJson('/api/user', $bearer)->assertUnauthorized()->assertExactJson(['message' => 'Unauthenticated.']);
    $target->refresh();
    expect($target->status)->toBe('inactive')
        ->and((bool) $target->getAttribute('must_change_password'))->toBe($requireChange)
        ->and($target->tokens()->sole()->getKey())->toBe($token->accessToken->getKey());

    Auth::forgetGuards();
    $this->actingAs($editor, 'web')->patchJson($statusRoute, ['status' => 'active'])
        ->assertOk()->assertJsonPath('data.status', 'active');
    Auth::forgetGuards();
    if ($requireChange) {
        Auth::shouldUse('web');
        $this->post(route('login.store'), ['username' => $target->username, 'password' => $password])
            ->assertRedirect()->assertSessionHasNoErrors();
        $this->assertAuthenticatedAs($target, 'web');
        $this->patch(route('password.change-required.update'), [
            'current_password' => $password,
            'password' => 'SyntheticBearerFinal#36',
            'password_confirmation' => 'SyntheticBearerFinal#36',
        ])->assertRedirect(route('home'))->assertSessionHasNoErrors();
        $this->post(route('logout'))->assertRedirect();
        Auth::forgetGuards();
    }
    $this->getJson('/api/user', $bearer)->assertOk()->assertJsonPath('id', $target->id);
    expect($target->tokens()->sole()->getKey())->toBe($token->accessToken->getKey());
})->with(['unchecked' => [false], 'checked' => [true]]);

it('rejects a stale own change after a newer administrative replacement', function () {
    $editor = temporaryPasswordEditor();
    $target = temporaryPasswordTarget();
    $data = temporaryPasswordEditPayload($target) + [
        'password' => 'SyntheticAdminNew#36',
        'password_confirmation' => 'SyntheticAdminNew#36',
        'require_password_change' => true,
    ];
    $this->actingAs($editor)->putJson(route('api.v1.users.update', $target), $data)->assertOk();
    $target->refresh();
    expect(Hash::check('SyntheticAdminNew#36', $target->getRawOriginal('password')))->toBeTrue()
        ->and((bool) $target->getAttribute('must_change_password'))->toBeTrue();
    $newHash = $target->getRawOriginal('password');

    Auth::forgetGuards();
    Auth::shouldUse('web');
    app('session.store')->flush();
    $cookieName = config('session.cookie');
    if (! is_string($cookieName) || $cookieName === '') {
        throw new RuntimeException('Expected a session cookie name.');
    }
    $login = $this->withCookie($cookieName, str_repeat('z', 40))->post(route('login.store'), [
        'username' => $target->username,
        'password' => 'SyntheticAdminNew#36',
    ])->assertRedirect()->assertSessionHasNoErrors();
    $this->assertAuthenticatedAs($target, 'web');
    $cookieValue = $login->getCookie($cookieName)?->getValue();
    if (! is_string($cookieValue) || $cookieValue === '') {
        throw new RuntimeException('Expected the freshly authenticated browser cookie.');
    }
    Auth::forgetGuards();
    app('session.store')->flush();
    $this->withCookie($cookieName, $cookieValue)->get(route('password.change-required.show'))->assertOk();
    $this->assertAuthenticatedAs($target, 'web');
    Auth::forgetGuards();
    app('session.store')->flush();
    $this->withCookie($cookieName, $cookieValue)->from(route('password.change-required.show'))
        ->patch(route('password.change-required.update'), [
            'current_password' => 'SyntheticCurrent#36',
            'password' => 'SyntheticStaleNew#36',
            'password_confirmation' => 'SyntheticStaleNew#36',
        ])->assertSessionHasErrors('current_password');
    $target->refresh();
    expect($target->getRawOriginal('password') === $newHash)->toBeTrue()
        ->and((bool) $target->getAttribute('must_change_password'))->toBeTrue();
});

it('redirects anonymous users from the mandatory change flow to login', function () {
    $this->get(route('password.change-required.show'))->assertRedirect(route('login'));
    $this->patch(route('password.change-required.update'), [
        'current_password' => 'SyntheticCurrent#36',
        'password' => 'SyntheticNew#36',
        'password_confirmation' => 'SyntheticNew#36',
    ])->assertRedirect(route('login'));
});

it('rejects an ineligible account before its mandatory change can mutate credentials', function (string $condition) {
    $target = temporaryPasswordTarget();
    if ($condition === 'roleless') {
        $target->syncRoles([]);
        $target->update(['status' => 'inactive']);
    } elseif ($condition === 'inactive') {
        $target->update(['status' => 'inactive']);
    } else {
        $target->delete();
    }
    $hash = $target->getRawOriginal('password');
    $status = $target->status;
    $response = $this->actingAs($target)->patchJson(route('password.change-required.update'), [
        'current_password' => 'SyntheticCurrent#36',
        'password' => 'SyntheticIneligibleNew#36',
        'password_confirmation' => 'SyntheticIneligibleNew#36',
    ]);
    expect(in_array($response->getStatusCode(), [401, 403], true))->toBeTrue()
        ->and($response->json('code'))->not->toBe('password_change_required');
    $protected = $this->getJson('/api/user');
    expect(in_array($protected->getStatusCode(), [401, 403], true))->toBeTrue()
        ->and($protected->json('code'))->not->toBe('password_change_required');
    $after = User::withTrashed()->findOrFail($target->id);
    expect($after->getRawOriginal('password') === $hash)->toBeTrue()
        ->and((bool) $after->getAttribute('must_change_password'))->toBeTrue()
        ->and($after->status)->toBe($status)
        ->and($after->trashed())->toBe($condition === 'archived');
})->with(['inactive', 'roleless', 'archived']);
