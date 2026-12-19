<?php

declare(strict_types=1);

use App\Enums\PermissionsEnum;
use App\Enums\RolesEnum;
use App\Models\User;
use App\Services\InstallationService;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\PermissionRegistrar;

it('keeps the installer bootstrap credential definitive', function () {
    $admin = app(InstallationService::class)->installPharmacySpanish([
        'business_name' => 'Synthetic Pharmacy',
        'first_name' => 'Synthetic',
        'last_name' => 'Administrator',
        'username' => 'synthetic-admin',
        'email' => 'synthetic-installer@example.test',
        'password' => 'SyntheticInstaller#36',
    ]);

    $admin->refresh();
    expect(Hash::check('SyntheticInstaller#36', $admin->getRawOriginal('password')))->toBeTrue()
        ->and($admin->getAttribute('must_change_password'))->toBeFalse();
    $this->withoutVite();
    $this->post(route('login.store'), [
        'username' => 'synthetic-admin',
        'password' => 'SyntheticInstaller#36',
    ])->assertRedirect()->assertSessionHasNoErrors();
    $this->assertAuthenticatedAs($admin);
    $this->get(route('home'))->assertOk();
});

it('authenticates an eligible pre-existing account after the real incremental upgrade', function () {
    $originalName = config('database.default');
    $originalConnections = config('database.connections');
    $original = DB::connection($originalName);
    expect(config("database.connections.{$originalName}.driver"))->toBe('sqlite')
        ->and(config("database.connections.{$originalName}.database"))->toBe(':memory:')
        ->and($original->transactionLevel())->toBe(1)
        ->and($original->getPdo()->inTransaction())->toBeTrue();
    if (config('session.driver') !== 'array' || config('cache.default') !== 'array'
        || config('permission.cache.store') !== 'default' || config('activitylog.database_connection') !== null) {
        throw new RuntimeException('Expected isolated array session/cache and the default activity connection.');
    }
    if (config('permission.teams') || config('permission.table_names.roles') !== 'roles'
        || config('permission.table_names.permissions') !== 'permissions'
        || config('permission.table_names.model_has_roles') !== 'model_has_roles'
        || config('permission.table_names.role_has_permissions') !== 'role_has_permissions'
        || config('permission.column_names.model_morph_key') !== 'model_id'
        || config('permission.column_names.role_pivot_key') !== null
        || config('permission.column_names.permission_pivot_key') !== null) {
        throw new RuntimeException('Expected the standard isolated permission table configuration.');
    }

    $fixtureName = 'temporary_password_legacy_login_memory';
    config(['database.connections' => [
        $fixtureName => [
            'driver' => 'sqlite',
            'database' => ':memory:',
            'prefix' => '',
            'foreign_key_constraints' => true,
        ],
    ]]);
    DB::setDefaultConnection($fixtureName);
    Schema::clearResolvedInstance('db.schema');
    app(PermissionRegistrar::class)->forgetCachedPermissions();

    try {
        $fixture = DB::connection($fixtureName);
        expect($fixture->transactionLevel())->toBe(0)
            ->and($fixture->getPdo()->inTransaction())->toBeFalse();
        foreach ([
            '2024_05_13_043313_create_users_table.php',
            '2025_04_19_214833_create_settings_table.php',
            '2025_07_06_153117_create_permission_tables.php',
            '2026_01_18_211908_create_stores_table.php',
            '2026_01_18_221551_create_store_user_table.php',
        ] as $file) {
            $migration = require database_path('migrations/' . $file);
            if (! $migration instanceof Migration || $migration->getConnection() !== null || ! is_callable([$migration, 'up'])) {
                throw new RuntimeException('Expected a prior migration using the isolated default connection.');
            }
            $migration->up();
        }
        $migrator = app('migrator');
        foreach ([
            '2026_02_08_002614_create_activity_log_table.php',
            '2026_02_08_002615_add_event_column_to_activity_log_table.php',
            '2026_02_08_002616_add_batch_uuid_column_to_activity_log_table.php',
        ] as $file) {
            require_once database_path('migrations/' . $file);
            $migration = $migrator->resolve(pathinfo($file, PATHINFO_FILENAME));
            if (! $migration instanceof Migration || $migration->getConnection() !== null || ! is_callable([$migration, 'up'])) {
                throw new RuntimeException('Expected an activity migration using the isolated default connection.');
            }
            $migration->up();
        }

        $authMigrationPath = database_path('migrations/2026_12_05_000000_add_admin_password_generation_to_users_table.php');
        if (is_file($authMigrationPath)) {
            $authMigration = require $authMigrationPath;
            if (! $authMigration instanceof Migration || $authMigration->getConnection() !== null || ! is_callable([$authMigration, 'up'])) {
                throw new RuntimeException('Expected the prior authentication migration to use the isolated default connection.');
            }
            $authMigration->up();
        }

        $hash = Hash::make('SyntheticEligibleLegacy#36');
        $id = $fixture->table('users')->insertGetId([
            'first_name' => 'Synthetic',
            'last_name' => 'Legacy',
            'email' => 'eligible-legacy@example.test',
            'username' => 'eligible-legacy',
            'status' => 'active',
            'password' => $hash,
        ]);
        $roleId = $fixture->table('roles')->insertGetId(['name' => RolesEnum::SALESMAN->value, 'guard_name' => 'web']);
        $permissionId = $fixture->table('permissions')->insertGetId(['name' => PermissionsEnum::USERS_VIEW->value, 'guard_name' => 'web']);
        $fixture->table('model_has_roles')->insert(['role_id' => $roleId, 'model_type' => User::class, 'model_id' => $id]);
        $fixture->table('role_has_permissions')->insert(['permission_id' => $permissionId, 'role_id' => $roleId]);
        $before = $fixture->table('users')->where('id', $id)->first();
        if ($before === null) {
            throw new RuntimeException('Expected the synthetic pre-upgrade account.');
        }
        expect(Schema::hasColumn('users', 'must_change_password'))->toBeFalse()
            ->and($before->password === $hash)->toBeTrue()
            ->and($before->status)->toBe('active')
            ->and($before->deleted_at)->toBeNull()
            ->and($fixture->table('model_has_roles')->where('model_id', $id)->where('role_id', $roleId)->exists())->toBeTrue();

        $paths = glob(database_path('migrations/*_add_must_change_password_to_users_table.php'));
        if ($paths === false || count($paths) !== 1) {
            throw new RuntimeException('Expected exactly one add_must_change_password_to_users_table incremental migration.');
        }
        $migration = require $paths[0];
        if (! $migration instanceof Migration || $migration->getConnection() !== null || ! is_callable([$migration, 'up'])) {
            throw new RuntimeException('Expected an incremental migration using the isolated default connection.');
        }
        $migration->up();
        $after = $fixture->table('users')->where('id', $id)->first();
        if ($after === null) {
            throw new RuntimeException('Expected the synthetic account to survive the upgrade.');
        }
        expect($after->password === $hash)->toBeTrue()
            ->and($after->status)->toBe('active')
            ->and($after->deleted_at)->toBeNull()
            ->and(in_array($after->must_change_password, [0, '0', false], true))->toBeTrue();

        $this->withoutVite();
        $this->post(route('login.store'), [
            'username' => 'eligible-legacy',
            'password' => 'SyntheticEligibleLegacy#36',
        ])->assertRedirect()->assertSessionHasNoErrors();
        $this->assertAuthenticatedAs(User::query()->findOrFail($id));
        $this->get(route('users'))->assertOk();
        expect($fixture->transactionLevel())->toBe(0)
            ->and($fixture->getPdo()->inTransaction())->toBeFalse()
            ->and($original->transactionLevel())->toBe(1)
            ->and($original->getPdo()->inTransaction())->toBeTrue();
    } finally {
        Auth::forgetGuards();
        DB::purge($fixtureName);
        config(['database.connections' => $originalConnections]);
        DB::setDefaultConnection($originalName);
        Schema::clearResolvedInstance('db.schema');
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
});

it('preserves an existing credential and lifecycle through the incremental temporary-password migration', function () {
    $originalName = config('database.default');
    $originalConnections = config('database.connections');
    $original = DB::connection($originalName);
    expect(config("database.connections.{$originalName}.driver"))->toBe('sqlite')
        ->and(config("database.connections.{$originalName}.database"))->toBe(':memory:')
        ->and($original->transactionLevel())->toBe(1)
        ->and($original->getPdo()->inTransaction())->toBeTrue();

    $fixtureName = 'temporary_password_legacy_memory';
    config(['database.connections' => [
        $fixtureName => [
            'driver' => 'sqlite',
            'database' => ':memory:',
            'prefix' => '',
            'foreign_key_constraints' => true,
        ],
    ]]);
    DB::setDefaultConnection($fixtureName);
    Schema::clearResolvedInstance('db.schema');

    try {
        $fixture = DB::connection($fixtureName);
        expect($fixture->transactionLevel())->toBe(0)
            ->and($fixture->getPdo()->inTransaction())->toBeFalse();

        $originalMigration = require database_path('migrations/2024_05_13_043313_create_users_table.php');
        if (! $originalMigration instanceof Migration || ! is_callable([$originalMigration, 'up'])) {
            throw new RuntimeException('Expected the original users migration.');
        }
        $originalMigration->up();
        $hash = Hash::make('SyntheticLegacyPassword#36');
        $id = $fixture->table('users')->insertGetId([
            'first_name' => 'Synthetic',
            'last_name' => 'Legacy',
            'email' => 'synthetic-legacy@example.test',
            'username' => 'synthetic-legacy',
            'status' => 'inactive',
            'password' => $hash,
            'deleted_at' => null,
        ]);
        $before = $fixture->table('users')->where('id', $id)->first();
        if ($before === null) {
            throw new RuntimeException('Expected the synthetic pre-upgrade account.');
        }
        expect(Schema::hasColumn('users', 'must_change_password'))->toBeFalse()
            ->and($before->password === $hash)->toBeTrue()
            ->and(Hash::check('SyntheticLegacyPassword#36', $before->password))->toBeTrue()
            ->and($before->status)->toBe('inactive')
            ->and($before->deleted_at)->toBeNull();

        $paths = glob(database_path('migrations/*_add_must_change_password_to_users_table.php'));
        if ($paths === false || count($paths) !== 1) {
            throw new RuntimeException('Expected exactly one add_must_change_password_to_users_table incremental migration.');
        }
        $migration = require $paths[0];
        if (! $migration instanceof Migration || $migration->getConnection() !== null || ! is_callable([$migration, 'up'])) {
            throw new RuntimeException('Expected an incremental migration using the isolated default connection.');
        }
        $migration->up();

        expect(Schema::hasColumn('users', 'must_change_password'))->toBeTrue();
        $after = $fixture->table('users')->where('id', $id)->first();
        if ($after === null) {
            throw new RuntimeException('Expected the synthetic account to survive the upgrade.');
        }
        expect($after->password === $hash)->toBeTrue()
            ->and(Hash::check('SyntheticLegacyPassword#36', $after->password))->toBeTrue()
            ->and($after->status)->toBe('inactive')
            ->and($after->deleted_at)->toBeNull()
            ->and(in_array($after->must_change_password, [0, '0', false], true))->toBeTrue()
            ->and($fixture->transactionLevel())->toBe(0)
            ->and($fixture->getPdo()->inTransaction())->toBeFalse();
    } finally {
        DB::purge($fixtureName);
        config(['database.connections' => $originalConnections]);
        DB::setDefaultConnection($originalName);
        Schema::clearResolvedInstance('db.schema');
    }
});
