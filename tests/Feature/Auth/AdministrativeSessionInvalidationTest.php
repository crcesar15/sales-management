<?php

declare(strict_types=1);

use App\Enums\PermissionsEnum;
use App\Enums\RolesEnum;
use App\Http\Middleware\Authenticate;
use App\Http\Middleware\EnsureAccountAccess;
use App\Http\Middleware\HandleInertiaRequests;
use App\Http\Requests\Api\Users\UpdateUserRequest as ApiUpdateUserRequest;
use App\Http\Requests\Users\UpdateUserRequest as WebUpdateUserRequest;
use App\Models\User;
use App\Services\AccountAccessService;
use App\Services\UserService;
use Illuminate\Routing\Route as RoutingRoute;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Validator;
use Inertia\Testing\AssertableInertia;
use PHPUnit\Framework\Assert;
use Spatie\Permission\Models\Role;

function requireAdministrativeInvalidationControl(string $name = 'home'): void
{
    Assert::assertTrue(class_exists(EnsureAccountAccess::class), 'Missing account access middleware prerequisite.');
    Assert::assertTrue(class_exists(AccountAccessService::class), 'Missing account access service prerequisite.');
    Assert::assertTrue(Schema::hasColumn('users', 'admin_password_generation'), 'Missing administrative generation schema prerequisite.');

    $router = app('router');
    Assert::assertSame(EnsureAccountAccess::class, $router->getMiddleware()['account.access'] ?? null, 'Missing account.access alias prerequisite.');
    $route = Route::getRoutes()->getByName($name);
    Assert::assertInstanceOf(RoutingRoute::class, $route, 'Missing protected route prerequisite: ' . $name);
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

function requireIntegratedAdministrativeEditContract(string $channel): void
{
    requireAdministrativeInvalidationControl($channel === 'web' ? 'users.update' : 'api.v1.users.update');
    Assert::assertTrue(Schema::hasColumn('users', 'must_change_password'), 'Missing AUTH-02 edit state prerequisite.');

    $request = $channel === 'web' ? app(WebUpdateUserRequest::class) : app(ApiUpdateUserRequest::class);
    $rules = $request->rules();
    Assert::assertArrayHasKey('require_password_change', $rules, 'Missing AUTH-02 edit input prerequisite.');
    Assert::assertIsArray($rules['require_password_change']);
    foreach ([true, false] as $value) {
        Assert::assertFalse(Validator::make(
            ['require_password_change' => $value],
            ['require_password_change' => $rules['require_password_change']],
        )->fails(), 'AUTH-02 edit input must accept boolean options.');
    }
}

it('persists an authorized administrative replacement and its forced-change option on the existing channel', function (
    string $channel,
    ?bool $option,
    bool $expected,
) {
    requireIntegratedAdministrativeEditContract($channel);

    $editorRole = Role::create(['name' => 'synthetic-replacement-editor', 'guard_name' => 'web']);
    $editorRole->givePermissionTo(PermissionsEnum::USERS_EDIT);
    $ordinaryRole = Role::findByName(RolesEnum::SALESMAN->value, 'web');
    $editor = User::factory()->create(['status' => 'active', 'username' => 'synthetic-replacement-editor']);
    $target = User::factory()->create(['status' => 'active', 'username' => 'synthetic-replacement-target']);
    $other = User::factory()->create(['status' => 'active', 'username' => 'synthetic-replacement-other']);
    $editor->assignRole($editorRole);
    $target->assignRole($ordinaryRole);
    $other->assignRole($ordinaryRole);

    expect($target->getRawOriginal('admin_password_generation'))->toBeNull()
        ->and($target->getRememberToken())->not->toBeEmpty();
    $targetRememberFingerprint = hash('sha256', $target->getRememberToken());
    $otherGeneration = $other->getRawOriginal('admin_password_generation');
    $otherPasswordFingerprint = hash('sha256', $other->getRawOriginal('password'));
    $otherState = $other->getRawOriginal('must_change_password');

    $input = [
        'first_name' => $target->first_name,
        'last_name' => $target->last_name,
        'email' => $target->email,
        'username' => $target->username,
        'status' => 'active',
        'roles' => [$ordinaryRole->id],
        'password' => 'SyntheticReplacementCurrent42!',
        'password_confirmation' => 'SyntheticReplacementCurrent42!',
    ];
    if ($option !== null) {
        $input['require_password_change'] = $option;
    }
    $this->actingAs($editor);
    if ($channel === 'web') {
        $this->put(route('users.update', $target), $input)
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('users'));
    } else {
        $this->putJson(route('api.v1.users.update', $target), $input)
            ->assertOk()
            ->assertJsonPath('data.id', $target->id)
            ->assertJsonMissingPath('data.must_change_password')
            ->assertJsonMissingPath('data.password');
    }

    $target->refresh();
    $other->refresh();
    expect(Hash::check('SyntheticReplacementCurrent42!', $target->password))->toBeTrue()
        ->and($target->getRawOriginal('admin_password_generation'))->not->toBeNull()
        ->and(hash_equals($targetRememberFingerprint, hash('sha256', (string) $target->getRememberToken())))->toBeFalse()
        ->and($target->getRawOriginal('must_change_password'))->not->toBeNull()
        ->and((bool) $target->getRawOriginal('must_change_password'))->toBe($expected)
        ->and($other->getRawOriginal('admin_password_generation'))->toBe($otherGeneration)
        ->and(hash_equals($otherPasswordFingerprint, hash('sha256', $other->getRawOriginal('password'))))->toBeTrue()
        ->and($other->getRawOriginal('must_change_password'))->toBe($otherState)
        ->and($other->status)->toBe('active')
        ->and($other->trashed())->toBeFalse();
})->with([
    'web checked' => ['web', true, true],
    'web unchecked' => ['web', false, false],
    'web omitted defaults false' => ['web', null, false],
    'api checked' => ['api', true, true],
    'api unchecked' => ['api', false, false],
    'api omitted defaults false' => ['api', null, false],
]);

it('preserves password and forced-change state on an administrative edit without replacement', function (
    string $channel,
    bool $existingState,
) {
    requireIntegratedAdministrativeEditContract($channel);

    $editorRole = Role::create(['name' => 'synthetic-ordinary-editor', 'guard_name' => 'web']);
    $editorRole->givePermissionTo(PermissionsEnum::USERS_EDIT);
    $ordinaryRole = Role::findByName(RolesEnum::SALESMAN->value, 'web');
    $editor = User::factory()->create(['status' => 'active', 'username' => 'synthetic-ordinary-editor']);
    $target = User::factory()->create(['status' => 'active', 'username' => 'synthetic-ordinary-target']);
    $editor->assignRole($editorRole);
    $target->assignRole($ordinaryRole);
    $target->forceFill(['must_change_password' => $existingState])->save();
    $target->refresh();
    expect($target->getRawOriginal('must_change_password'))->not->toBeNull()
        ->and((bool) $target->getRawOriginal('must_change_password'))->toBe($existingState);

    $generation = $target->getRawOriginal('admin_password_generation');
    $passwordFingerprint = hash('sha256', $target->getRawOriginal('password'));
    $rememberFingerprint = hash('sha256', (string) $target->getRememberToken());
    $input = [
        'first_name' => $target->first_name,
        'last_name' => $target->last_name,
        'email' => $target->email,
        'username' => $target->username,
        'status' => 'active',
        'roles' => [$ordinaryRole->id],
        'require_password_change' => ! $existingState,
    ];

    $this->actingAs($editor);
    if ($channel === 'web') {
        $this->put(route('users.update', $target), $input)
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('users'));
    } else {
        $this->putJson(route('api.v1.users.update', $target), $input)
            ->assertOk()
            ->assertJsonPath('data.id', $target->id)
            ->assertJsonMissingPath('data.must_change_password')
            ->assertJsonMissingPath('data.password');
    }

    $target->refresh();
    expect($target->getRawOriginal('must_change_password'))->not->toBeNull()
        ->and((bool) $target->getRawOriginal('must_change_password'))->toBe($existingState)
        ->and($target->getRawOriginal('admin_password_generation'))->toBe($generation)
        ->and(hash_equals($passwordFingerprint, hash('sha256', $target->getRawOriginal('password'))))->toBeTrue()
        ->and(hash_equals($rememberFingerprint, hash('sha256', (string) $target->getRememberToken())))->toBeTrue();
})->with([
    'web prior false' => ['web', false],
    'web prior true' => ['web', true],
    'api prior false' => ['api', false],
    'api prior true' => ['api', true],
]);

it('records an administrative password replacement and invalidates the previous remember credential', function () {
    requireAdministrativeInvalidationControl();

    $user = User::factory()->create();
    $beforeGeneration = $user->getRawOriginal('admin_password_generation');
    $beforeRemember = $user->getRememberToken();
    expect($beforeGeneration)->toBeNull()->and($beforeRemember)->not->toBeEmpty();

    app(UserService::class)->update($user, ['password' => 'SyntheticReplacement42!']);
    $user->refresh();

    expect(Hash::check('SyntheticReplacement42!', $user->password))->toBeTrue()
        ->and($user->getRawOriginal('admin_password_generation'))->not->toBeNull()
        ->and($user->getRememberToken())->not->toBe($beforeRemember);
});

it('authenticates the eligible account with its current replacement password and returns its identity', function () {
    requireAdministrativeInvalidationControl();

    $role = Role::findByName(RolesEnum::SALESMAN->value, 'web');
    $user = User::factory()->create(['status' => 'active', 'username' => 'synthetic-fresh-login']);
    $user->assignRole($role);
    expect($user->getRawOriginal('admin_password_generation'))->toBeNull();

    app(UserService::class)->update($user, ['password' => 'SyntheticCurrentPassword42!']);
    $user->refresh();
    expect($user->getRawOriginal('admin_password_generation'))->not->toBeNull()
        ->and(Hash::check('SyntheticCurrentPassword42!', $user->password))->toBeTrue()
        ->and($user->status)->toBe('active')
        ->and($user->trashed())->toBeFalse();

    $this->post(route('login.store'), [
        'username' => $user->username,
        'password' => 'SyntheticCurrentPassword42!',
    ])->assertRedirect(route('home'));

    $this->app->make('auth')->forgetGuards();
    $this->get(route('home'))->assertSuccessful()
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->component('Dashboard/Index')
            ->where('auth.user.id', $user->id)
            ->where('auth.user.email', $user->email));
});

it('leaves the administrative generation, password and remember credential unchanged without a password replacement', function () {
    requireAdministrativeInvalidationControl();

    $user = User::factory()->create();
    $beforeGeneration = $user->getRawOriginal('admin_password_generation');
    $beforePassword = $user->getRawOriginal('password');
    $beforeRemember = $user->getRememberToken();

    app(UserService::class)->update($user, ['first_name' => 'Synthetic']);
    $user->refresh();

    expect($user->getRawOriginal('admin_password_generation'))->toBe($beforeGeneration)
        ->and($user->getRawOriginal('password'))->toBe($beforePassword)
        ->and($user->getRememberToken())->toBe($beforeRemember);
});

it('rolls back the password, generation and remembered credential together', function () {
    requireAdministrativeInvalidationControl();

    $user = User::factory()->create();
    $beforeGeneration = $user->getRawOriginal('admin_password_generation');
    $beforePassword = $user->getRawOriginal('password');
    $beforeRemember = $user->getRememberToken();

    try {
        DB::transaction(function () use ($user): void {
            app(UserService::class)->update($user, ['password' => 'SyntheticReplacement42!']);
            throw new RuntimeException('Roll back the synthetic replacement.');
        });
        Assert::fail('The synthetic transaction must roll back.');
    } catch (RuntimeException $exception) {
        expect($exception->getMessage())->toBe('Roll back the synthetic replacement.');
    }

    $user->refresh();
    expect($user->getRawOriginal('admin_password_generation'))->toBe($beforeGeneration)
        ->and($user->getRawOriginal('password'))->toBe($beforePassword)
        ->and($user->getRememberToken())->toBe($beforeRemember);
});

it('does not change credentials or generation when an authorized replacement fails validation', function () {
    requireAdministrativeInvalidationControl('api.v1.users.update');
    requireAdministrativeInvalidationControl();

    $editor = User::factory()->create();
    $role = Role::create(['name' => 'synthetic-user-editor', 'guard_name' => 'web']);
    $role->givePermissionTo(PermissionsEnum::USERS_EDIT);
    $editor->assignRole($role);
    $target = User::factory()->create();
    $target->assignRole($role);
    $beforePassword = $target->getRawOriginal('password');
    $beforeGeneration = $target->getRawOriginal('admin_password_generation');
    $beforeRemember = $target->getRememberToken();

    $this->actingAs($editor)
        ->putJson(route('api.v1.users.update', $target), [
            'first_name' => $target->first_name,
            'last_name' => $target->last_name,
            'email' => $target->email,
            'username' => $target->username,
            'status' => $target->status,
            'password' => 'SyntheticReplacement42!',
            'password_confirmation' => 'SyntheticDifferent42!',
        ])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('password');

    $target->refresh();
    expect($target->getRawOriginal('password'))->toBe($beforePassword)
        ->and($target->getRawOriginal('admin_password_generation'))->toBe($beforeGeneration)
        ->and($target->getRememberToken())->toBe($beforeRemember);

    $this->get(route('home'))->assertSuccessful();
});

it('preserves the normally authenticated editor after a failed own-account edit', function () {
    requireAdministrativeInvalidationControl();
    requireAdministrativeInvalidationControl('users.update');

    $role = Role::create(['name' => 'synthetic-self-editor', 'guard_name' => 'web']);
    $role->givePermissionTo(PermissionsEnum::USERS_EDIT);
    $user = User::factory()->create([
        'status' => 'active',
        'username' => 'synthetic-self-editor',
        'password' => 'SyntheticSelfEditor42!',
    ]);
    $user->assignRole($role);
    $before = User::query()->whereKey($user->getKey())->firstOrFail()->getRawOriginal();
    $beforeRoleIds = $user->roles()->orderBy('roles.id')->pluck('roles.id')->all();

    $this->post(route('login.store'), [
        'username' => $user->username,
        'password' => 'SyntheticSelfEditor42!',
    ])->assertRedirect(route('home'));
    $this->app->make('auth')->forgetGuards();
    $this->get(route('home'))->assertSuccessful()
        ->assertInertia(fn (AssertableInertia $page) => $page->where('auth.user.id', $user->id));

    $this->app->make('auth')->forgetGuards();
    $this->from(route('home'))->put(route('users.update', $user), [
        'first_name' => $user->first_name,
        'last_name' => $user->last_name,
        'email' => $user->email,
        'username' => $user->username,
        'status' => 'active',
        'roles' => [$role->id],
        'password' => 'SyntheticProposed42!',
        'password_confirmation' => 'SyntheticMismatch42!',
    ])->assertRedirect(route('home'))->assertSessionHasErrors('password');

    expect($user->fresh()->getRawOriginal())->toBe($before)
        ->and($user->roles()->orderBy('roles.id')->pluck('roles.id')->all())->toBe($beforeRoleIds);
    $this->app->make('auth')->forgetGuards();
    $this->get(route('home'))->assertSuccessful()
        ->assertInertia(fn (AssertableInertia $page) => $page->where('auth.user.id', $user->id));
});

it('preserves the normally authenticated editor after an ordinary own-account edit', function () {
    requireAdministrativeInvalidationControl();
    requireAdministrativeInvalidationControl('users.update');

    $role = Role::create(['name' => 'synthetic-ordinary-self-editor', 'guard_name' => 'web']);
    $role->givePermissionTo(PermissionsEnum::USERS_EDIT);
    $user = User::factory()->create([
        'status' => 'active',
        'username' => 'synthetic-ordinary-self-editor',
        'password' => 'SyntheticOrdinaryEditor42!',
    ]);
    $user->assignRole($role);
    $this->post(route('login.store'), [
        'username' => $user->username,
        'password' => 'SyntheticOrdinaryEditor42!',
    ])->assertRedirect(route('home'));
    $this->app->make('auth')->forgetGuards();
    $this->get(route('home'))->assertSuccessful()
        ->assertInertia(fn (AssertableInertia $page) => $page->where('auth.user.id', $user->id));

    $user->refresh();
    $generationBefore = $user->getRawOriginal('admin_password_generation');
    $passwordFingerprint = hash('sha256', $user->getRawOriginal('password'));
    $rememberFingerprint = hash('sha256', (string) $user->getRememberToken());
    $this->app->make('auth')->forgetGuards();
    $this->put(route('users.update', $user), [
        'first_name' => 'SyntheticOrdinary',
        'last_name' => $user->last_name,
        'email' => $user->email,
        'username' => $user->username,
        'status' => 'active',
        'roles' => [$role->id],
    ])->assertSessionHasNoErrors()->assertRedirect(route('users'));

    $user->refresh();
    expect($user->first_name)->toBe('SyntheticOrdinary')
        ->and($user->getRawOriginal('admin_password_generation') === $generationBefore)->toBeTrue()
        ->and(hash_equals($passwordFingerprint, hash('sha256', $user->getRawOriginal('password'))))->toBeTrue()
        ->and(hash_equals($rememberFingerprint, hash('sha256', (string) $user->getRememberToken())))->toBeTrue()
        ->and($user->hasRole($role))->toBeTrue()
        ->and($user->status)->toBe('active');
    $this->app->make('auth')->forgetGuards();
    $this->get(route('home'))->assertSuccessful()
        ->assertInertia(fn (AssertableInertia $page) => $page->where('auth.user.id', $user->id));
});

it('retains an unaffected eligible synthetic legacy-session fixture after another account password is replaced', function () {
    requireAdministrativeInvalidationControl();

    $unaffected = User::factory()->create();
    $changed = User::factory()->create();
    $role = Role::findByName(RolesEnum::SALESMAN->value, 'web');
    $unaffected->assignRole($role);
    $changed->assignRole($role);
    expect($unaffected->getRawOriginal('admin_password_generation'))->toBeNull();

    app(UserService::class)->update($changed, ['password' => 'SyntheticReplacement42!']);
    expect($changed->fresh()->getRawOriginal('admin_password_generation'))->not->toBeNull()
        ->and($unaffected->fresh()->getRawOriginal('admin_password_generation'))->toBeNull();

    // This is an injected fixture, not evidence of a real pre-cutover session.
    $this->withSession([auth()->guard('web')->getName() => $unaffected->id])
        ->get(route('home'))
        ->assertSuccessful()
        ->assertInertia(fn (AssertableInertia $page) => $page->where('auth.user.id', $unaffected->id));
});

it('retains the normally authenticated unaffected account without a recorded replacement', function () {
    requireAdministrativeInvalidationControl();

    $role = Role::findByName(RolesEnum::SALESMAN->value, 'web');
    $unaffected = User::factory()->create([
        'status' => 'active', 'username' => 'synthetic-unaffected-login', 'password' => 'SyntheticUnaffectedLogin42!',
    ]);
    $changed = User::factory()->create(['status' => 'active']);
    $unaffected->assignRole($role);
    $changed->assignRole($role);
    expect($unaffected->getRawOriginal('admin_password_generation'))->toBeNull();

    $this->post(route('login.store'), [
        'username' => $unaffected->username, 'password' => 'SyntheticUnaffectedLogin42!',
    ])->assertRedirect(route('home'));
    $this->app->make('auth')->forgetGuards();
    $this->get(route('home'))->assertSuccessful()
        ->assertInertia(fn (AssertableInertia $page) => $page->where('auth.user.id', $unaffected->id));

    app(UserService::class)->update($changed, ['password' => 'SyntheticOtherReplacement42!']);
    expect($changed->fresh()->getRawOriginal('admin_password_generation'))->not->toBeNull()
        ->and($unaffected->fresh()->getRawOriginal('admin_password_generation'))->toBeNull();
    $this->app->make('auth')->forgetGuards();
    $this->get(route('home'))->assertSuccessful()
        ->assertInertia(fn (AssertableInertia $page) => $page->where('auth.user.id', $unaffected->id));
});

it('preserves a normally authenticated account after a rolled-back replacement', function () {
    requireAdministrativeInvalidationControl();

    $role = Role::findByName(RolesEnum::SALESMAN->value, 'web');
    $user = User::factory()->create([
        'status' => 'active', 'username' => 'synthetic-rollback-login', 'password' => 'SyntheticRollbackLogin42!',
    ]);
    $user->assignRole($role);
    $before = $user->getRawOriginal('admin_password_generation');
    $this->post(route('login.store'), [
        'username' => $user->username, 'password' => 'SyntheticRollbackLogin42!',
    ])->assertRedirect(route('home'));
    $this->app->make('auth')->forgetGuards();
    $this->get(route('home'))->assertSuccessful()
        ->assertInertia(fn (AssertableInertia $page) => $page->where('auth.user.id', $user->id));

    try {
        DB::transaction(function () use ($user): void {
            app(UserService::class)->update($user, ['password' => 'SyntheticRolledBack42!']);
            throw new RuntimeException('Roll back the synthetic continuity fixture.');
        });
        Assert::fail('The synthetic transaction must roll back.');
    } catch (RuntimeException $exception) {
        expect($exception->getMessage())->toBe('Roll back the synthetic continuity fixture.');
    }
    expect($user->fresh()->getRawOriginal('admin_password_generation'))->toBe($before);
    $this->app->make('auth')->forgetGuards();
    $this->get(route('home'))->assertSuccessful()
        ->assertInertia(fn (AssertableInertia $page) => $page->where('auth.user.id', $user->id));
});

it('preserves another eligible account generation and credential when a different account password is replaced', function () {
    requireAdministrativeInvalidationControl();

    $role = Role::findByName(RolesEnum::SALESMAN->value, 'web');
    $unaffected = User::factory()->create(['status' => 'active']);
    $changed = User::factory()->create(['status' => 'active']);
    $unaffected->assignRole($role);
    $changed->assignRole($role);

    // Establish a real non-null generation through the same service boundary.
    app(UserService::class)->update($unaffected, ['password' => 'SyntheticUnaffected42!']);
    $unaffected->refresh();
    $generationBefore = $unaffected->getRawOriginal('admin_password_generation');
    $passwordBefore = $unaffected->getRawOriginal('password');
    expect($generationBefore)->not->toBeNull()
        ->and(Hash::check('SyntheticUnaffected42!', $unaffected->password))->toBeTrue();
    expect($changed->getRawOriginal('admin_password_generation'))->toBeNull();

    app(UserService::class)->update($changed, ['password' => 'SyntheticChanged42!']);

    $unaffected->refresh();
    $changed->refresh();
    expect($changed->getRawOriginal('admin_password_generation'))->not->toBeNull()
        ->and(Hash::check('SyntheticChanged42!', $changed->password))->toBeTrue()
        ->and($unaffected->getRawOriginal('admin_password_generation'))->toBe($generationBefore)
        ->and($unaffected->getRawOriginal('password'))->toBe($passwordBefore)
        ->and(Hash::check('SyntheticUnaffected42!', $unaffected->password))->toBeTrue()
        ->and($unaffected->status)->toBe('active')
        ->and($unaffected->trashed())->toBeFalse();
});

it('keeps the same normally authenticated account after it replaces another account password', function () {
    requireAdministrativeInvalidationControl();
    requireAdministrativeInvalidationControl('users.update');

    $editorRole = Role::create(['name' => 'synthetic-continuity-editor', 'guard_name' => 'web']);
    $editorRole->givePermissionTo(PermissionsEnum::USERS_EDIT);
    $targetRole = Role::findByName(RolesEnum::SALESMAN->value, 'web');
    $editor = User::factory()->create(['status' => 'active', 'username' => 'synthetic-editor']);
    $target = User::factory()->create(['status' => 'active', 'username' => 'synthetic-target']);
    $editor->assignRole($editorRole);
    $target->assignRole($targetRole);

    app(UserService::class)->update($editor, ['password' => 'SyntheticEditorCurrent42!']);
    $editor->refresh();
    $generation = $editor->getRawOriginal('admin_password_generation');
    expect($generation)->not->toBeNull()
        ->and(Hash::check('SyntheticEditorCurrent42!', $editor->password))->toBeTrue();

    $this->post(route('login.store'), [
        'username' => $editor->username,
        'password' => 'SyntheticEditorCurrent42!',
    ])->assertRedirect(route('home'));

    // Resolve the next request from the ordinary session, not a cached guard.
    $this->app->make('auth')->forgetGuards();
    $this->get(route('home'))->assertSuccessful()
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->component('Dashboard/Index')
            ->where('auth.user.id', $editor->id)
            ->where('auth.user.email', $editor->email));

    $this->app->make('auth')->forgetGuards();
    $this->put(route('users.update', $target), [
        'first_name' => $target->first_name,
        'last_name' => $target->last_name,
        'email' => $target->email,
        'username' => $target->username,
        'status' => 'active',
        'roles' => [$targetRole->id],
        'password' => 'SyntheticTargetCurrent42!',
        'password_confirmation' => 'SyntheticTargetCurrent42!',
    ])->assertSessionHasNoErrors()->assertRedirect(route('users'));

    $target->refresh();
    expect($target->getRawOriginal('admin_password_generation'))->not->toBeNull()
        ->and(Hash::check('SyntheticTargetCurrent42!', $target->password))->toBeTrue()
        ->and($editor->fresh()->getRawOriginal('admin_password_generation'))->toBe($generation);

    $this->app->make('auth')->forgetGuards();
    $this->get(route('home'))->assertSuccessful()
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->component('Dashboard/Index')
            ->where('auth.user.id', $editor->id)
            ->where('auth.user.email', $editor->email));
});
