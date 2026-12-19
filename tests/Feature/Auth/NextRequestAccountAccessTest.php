<?php

declare(strict_types=1);

use App\Enums\CashMovementType;
use App\Enums\CashRegisterShiftStatus;
use App\Enums\PermissionsEnum;
use App\Enums\RolesEnum;
use App\Enums\UserLocale;
use App\Http\Middleware\Authenticate;
use App\Http\Middleware\EnsureAccountAccess;
use App\Http\Middleware\HandleInertiaRequests;
use App\Models\CashRegister;
use App\Models\CashRegisterMovement;
use App\Models\CashRegisterShift;
use App\Models\Store;
use App\Models\User;
use App\Services\AccountAccessService;
use App\Services\UserService;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Auth\SessionGuard;
use Illuminate\Routing\Route as RoutingRoute;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Inertia\Testing\AssertableInertia;
use PHPUnit\Framework\Assert;
use Spatie\Permission\Models\Role;

/**
 * Stop before protected HTTP requests unless the agreed control is installed
 * and ordered after identity resolution on every route exercised by this file.
 */
function requireAccountAccessPipeline(?RoutingRoute $route): void
{
    Assert::assertInstanceOf(RoutingRoute::class, $route, 'Missing protected route prerequisite.');
    Assert::assertTrue(class_exists(EnsureAccountAccess::class), 'Missing account access middleware prerequisite.');
    Assert::assertTrue(class_exists(AccountAccessService::class), 'Missing account access service prerequisite.');
    Assert::assertTrue(Schema::hasColumn('users', 'admin_password_generation'), 'Missing administrative generation schema prerequisite.');

    $router = app('router');
    Assert::assertSame(EnsureAccountAccess::class, $router->getMiddleware()['account.access'] ?? null, 'Missing account.access alias prerequisite.');

    $middleware = $router->gatherRouteMiddleware($route);
    $auth = array_search(Authenticate::class, $middleware, true);
    if ($auth === false) {
        $auth = array_search(Authenticate::class . ':sanctum', $middleware, true);
    }
    $account = array_search(EnsureAccountAccess::class, $middleware, true);

    Assert::assertNotFalse($auth, 'Missing identity middleware prerequisite.');
    Assert::assertNotFalse($account, 'Missing account access route prerequisite.');
    Assert::assertLessThan($account, $auth, 'Identity must resolve before account access.');
    if ($auth === array_search(Authenticate::class, $middleware, true)) {
        $inertia = array_search(HandleInertiaRequests::class, $middleware, true);
        Assert::assertNotFalse($inertia, 'Missing web Inertia middleware prerequisite.');
        Assert::assertLessThan($inertia, $account, 'Account access must precede protected Inertia data.');
    }
}

function accountAccessIdentityRoute(): RoutingRoute
{
    foreach (Route::getRoutes()->getRoutes() as $route) {
        if ($route->uri() === 'api/user' && in_array('GET', $route->methods(), true)) {
            return $route;
        }
    }

    Assert::fail('Missing API identity route prerequisite.');
}

it('rejects the next web mutation for an ineligible cashier without changing preferences or the open shift', function (string $state) {
    requireAccountAccessPipeline(Route::getRoutes()->getByName('user-preferences.update'));

    $role = Role::create(['name' => 'synthetic-shift-cashier', 'guard_name' => 'web']);
    $role->givePermissionTo([PermissionsEnum::POS_ACCESS, PermissionsEnum::SHIFTS_OPEN, PermissionsEnum::CASH_MOVEMENTS_CREATE]);
    $user = User::factory()->create([
        'status' => 'active',
        'username' => 'synthetic-shift-cashier',
        'password' => 'SyntheticCashier42!',
        'locale' => UserLocale::ENGLISH,
    ]);
    $user->assignRole($role);
    $store = Store::factory()->create(['status' => 'active']);
    $register = CashRegister::factory()->create(['store_id' => $store->id]);
    $shift = CashRegisterShift::factory()->create([
        'cash_register_id' => $register->id,
        'user_id' => $user->id,
        'status' => CashRegisterShiftStatus::OPEN->value,
        'closed_at' => null,
    ]);
    $user->stores()->attach($store->id);
    CashRegisterMovement::factory()->create([
        'cash_register_shift_id' => $shift->id,
        'user_id' => $user->id,
        'type' => CashMovementType::CASH_IN->value,
    ]);
    expect($shift->status)->toBe(CashRegisterShiftStatus::OPEN)
        ->and($shift->closed_at)->toBeNull()
        ->and($shift->user_id)->toBe($user->id);

    $this->post(route('login.store'), [
        'username' => $user->username,
        'password' => 'SyntheticCashier42!',
    ])->assertRedirect(route('home'));
    Auth::forgetGuards();
    $this->patch(route('user-preferences.update'), ['locale' => UserLocale::SPANISH->value])
        ->assertSessionHasNoErrors()
        ->assertRedirect();
    expect(User::query()->findOrFail($user->id)->locale)->toBe(UserLocale::SPANISH);

    $shiftBefore = CashRegisterShift::query()->whereKey($shift->getKey())->firstOrFail()->getRawOriginal();
    $history = static fn (): array => [
        'movements' => $shift->movements()->orderBy('id')->get()->map(fn ($row) => $row->getRawOriginal())->all(),
        'sales' => $shift->salesOrders()->orderBy('id')->get()->map(fn ($row) => $row->getRawOriginal())->all(),
        'payments' => $shift->salesOrderPayments()->orderBy('id')->get()->map(fn ($row) => $row->getRawOriginal())->all(),
    ];
    $historyBefore = $history();
    expect($historyBefore['movements'])->toHaveCount(1);

    if ($state === 'inactive') {
        app(UserService::class)->updateStatus($user, 'inactive');
    } else {
        app(UserService::class)->delete($user);
    }

    $ineligible = User::withTrashed()->findOrFail($user->id);
    expect($ineligible->status)->toBe($state)
        ->and($ineligible->trashed())->toBe($state === 'archived');
    expect(CashRegisterShift::query()->findOrFail($shift->id)->getRawOriginal())->toBe($shiftBefore)
        ->and($history())->toBe($historyBefore);
    Auth::forgetGuards();
    $this->patch(route('user-preferences.update'), ['locale' => UserLocale::ENGLISH->value])
        ->assertRedirect(route('login'));

    expect(User::withTrashed()->findOrFail($user->id)->locale)->toBe(UserLocale::SPANISH)
        ->and(CashRegisterShift::query()->findOrFail($shift->id)->getRawOriginal())->toBe($shiftBefore)
        ->and(CashRegisterShift::query()->findOrFail($shift->id)->status)->toBe(CashRegisterShiftStatus::OPEN)
        ->and(CashRegisterShift::query()->findOrFail($shift->id)->user_id)->toBe($user->id)
        ->and(CashRegisterShift::query()->findOrFail($shift->id)->closed_at)->toBeNull()
        ->and($history())->toBe($historyBefore);
})->with(['inactive', 'archived']);

it('allows an eligible account to update its own preferences', function () {
    requireAccountAccessPipeline(Route::getRoutes()->getByName('user-preferences.update'));

    $user = User::factory()->create(['locale' => UserLocale::SPANISH]);

    $this->withSession([auth()->guard('web')->getName() => $user->id])
        ->patch(route('user-preferences.update'), ['locale' => UserLocale::ENGLISH->value])
        ->assertRedirect();

    expect(User::query()->findOrFail($user->id)->locale)->toBe(UserLocale::ENGLISH);
});

it('denies remembered web authentication after the account becomes ineligible', function (string $state) {
    requireAccountAccessPipeline(Route::getRoutes()->getByName('home'));

    $password = 'SyntheticRememberedCashier42!';
    $user = User::factory()->create(['status' => 'active', 'password' => $password]);
    $user->assignRole(RolesEnum::SALESMAN);
    $login = $this->post(route('login.store'), [
        'username' => $user->username,
        'password' => $password,
        'remember' => true,
    ])->assertRedirect(route('home'));
    $this->assertAuthenticatedAs($user);
    $guard = Auth::guard('web');
    $sessionCookie = config('session.cookie');
    if (! $guard instanceof SessionGuard || ! is_string($sessionCookie) || $sessionCookie === '') {
        throw new RuntimeException('Expected the web session guard and its session cookie name.');
    }
    $recallerName = $guard->getRecallerName();
    $recaller = $login->getCookie($recallerName)?->getValue();
    if (! is_string($recaller) || $recaller === '') {
        throw new RuntimeException('Expected the synthetic remember cookie.');
    }

    Auth::forgetGuards();
    app('session.store')->flush();
    $this->withCookie($sessionCookie, str_repeat('c', 40))->withCookie($recallerName, $recaller)
        ->get(route('home'))->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page->where('auth.user.id', $user->id));
    $guard = Auth::guard('web');
    expect($guard instanceof SessionGuard && $guard->viaRemember())->toBeTrue();

    $service = app(UserService::class);
    if ($state === 'inactive') {
        $service->updateStatus($user, 'inactive');
    } else {
        $service->delete($user);
    }
    $retired = User::withTrashed()->findOrFail($user->id);
    expect($retired->status)->toBe($state)
        ->and($retired->trashed())->toBe($state === 'archived');
    Auth::forgetGuards();
    app('session.store')->flush();
    $this->withCookie($sessionCookie, str_repeat('d', 40))->withCookie($recallerName, $recaller)
        ->get(route('home'))->assertRedirect(route('login'));
    $this->assertGuest('web');
    expect(User::withTrashed()->findOrFail($user->id)->getRawOriginal())->toBe($retired->getRawOriginal());
})->with(['inactive', 'archived']);

it('rejects an ineligible account on the existing token identity endpoint', function (string $state) {
    requireAccountAccessPipeline(accountAccessIdentityRoute());

    $user = User::factory()->create();
    $token = $user->createToken('synthetic-account-access')->plainTextToken;
    $this->withToken($token)->getJson('/api/user')->assertOk()->assertJsonPath('id', $user->id);
    Auth::forgetGuards();
    Auth::shouldUse('web');

    if ($state === 'inactive') {
        $user->update(['status' => 'inactive']);
    } else {
        $user->delete();
    }

    $this->withToken($token)->getJson('/api/user')->assertUnauthorized();
})->with(['inactive', 'archived']);

it('preserves the identity response for an eligible independent token', function () {
    requireAccountAccessPipeline(accountAccessIdentityRoute());

    $user = User::factory()->create();
    $token = $user->createToken('synthetic-account-access')->plainTextToken;

    $this->withToken($token)->getJson('/api/user')
        ->assertSuccessful()
        ->assertJsonPath('id', $user->id);
});

it('preserves inactive status and denies operation after a valid account-holder password recovery', function () {
    requireAccountAccessPipeline(Route::getRoutes()->getByName('home'));

    Notification::fake();
    $user = User::factory()->create(['status' => 'inactive', 'username' => 'synthetic-inactive-recovery']);
    $user->assignRole(RolesEnum::SALESMAN);
    $name = [$user->first_name, $user->last_name, $user->username];
    $password = 'SyntheticRecovery42!';

    $this->post(route('password.email'), ['email' => $user->email])
        ->assertSessionHasNoErrors();
    Notification::assertSentTo($user, ResetPassword::class);
    $token = Notification::sent($user, ResetPassword::class)->sole()->token;

    $this->post(route('password.reset.update'), [
        'token' => $token,
        'email' => $user->email,
        'password' => $password,
        'password_confirmation' => $password,
    ])->assertSessionHasNoErrors();

    $recovered = User::query()->findOrFail($user->id);
    expect(Hash::check($password, $recovered->password))->toBeTrue()
        ->and($recovered->status)->toBe('inactive')
        ->and($recovered->deleted_at)->toBeNull()
        ->and([$recovered->first_name, $recovered->last_name, $recovered->username])->toBe($name);

    // Authentication may reject earlier; only the final operational boundary
    // is prescribed. The recovery flow's own session policy is not assumed.
    Auth::forgetGuards();
    $this->post(route('login.store'), ['username' => $user->username, 'password' => $password]);
    Auth::forgetGuards();
    $this->get(route('home'))->assertRedirect(route('login'));
    $after = User::withTrashed()->findOrFail($user->id);
    expect($after->status)->toBe('inactive')
        ->and($after->deleted_at)->toBeNull()
        ->and([$after->first_name, $after->last_name, $after->username])->toBe($name);
});

it('allows an eligible account to sign in with its definitive recovered password', function () {
    requireAccountAccessPipeline(Route::getRoutes()->getByName('home'));
    Assert::assertTrue(Schema::hasColumn('users', 'must_change_password'), 'Missing AUTH-02 recovery state prerequisite.');

    Notification::fake();
    $user = User::factory()->create(['status' => 'active', 'username' => 'synthetic-recovery-user']);
    $user->assignRole(RolesEnum::SALESMAN);
    $user->forceFill(['must_change_password' => true])->save();
    $password = 'SyntheticRecoveredCurrent42!';

    $this->post(route('password.email'), ['email' => $user->email])->assertSessionHasNoErrors();
    Notification::assertSentTo($user, ResetPassword::class);
    $token = Notification::sent($user, ResetPassword::class)->sole()->token;
    $this->post(route('password.reset.update'), [
        'token' => $token,
        'email' => $user->email,
        'password' => $password,
        'password_confirmation' => $password,
    ])->assertSessionHasNoErrors();

    $recovered = User::query()->findOrFail($user->id);
    expect($recovered->status)->toBe('active')
        ->and($recovered->trashed())->toBeFalse()
        ->and($recovered->getRawOriginal('must_change_password'))->not->toBeNull()
        ->and((bool) $recovered->getRawOriginal('must_change_password'))->toBeFalse()
        ->and(Hash::check($password, $recovered->password))->toBeTrue();

    // Recovery's session policy is not under test; start a normal login either way.
    Auth::forgetGuards();
    if (auth()->check()) {
        $this->post(route('logout'))->assertRedirect();
    }
    Auth::forgetGuards();
    $this->post(route('login.store'), [
        'username' => $user->username,
        'password' => $password,
    ])->assertRedirect(route('home'));
    Auth::forgetGuards();
    $this->get(route('home'))->assertSuccessful()
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->component('Dashboard/Index')
            ->where('auth.user.id', $user->id));
});

it('keeps an archived account archived when recovery is requested', function () {
    Notification::fake();
    $user = User::factory()->create(['status' => 'archived']);
    $user->delete();
    $before = User::withTrashed()->findOrFail($user->id)->getRawOriginal();

    $this->post(route('password.email'), ['email' => $user->email]);

    Notification::assertNotSentTo($user, ResetPassword::class);
    $archived = User::withTrashed()->findOrFail($user->id);
    expect($archived->trashed())->toBeTrue()
        ->and($archived->getRawOriginal())->toBe($before);
});
