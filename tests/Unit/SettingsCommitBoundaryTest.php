<?php

declare(strict_types=1);

use App\Enums\PermissionsEnum;
use App\Http\Middleware\HandleInertiaRequests;
use App\Models\Setting;
use App\Models\User;
use App\Services\InstallationService;
use App\Services\SettingsService;
use Database\Seeders\InitialData\PharmacySpanishSeeder;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\RoleSeeder;
use Database\Seeders\SettingsSeeder;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\PendingCommand;
use Tests\TestCase;

// Outside Feature deliberately: its RefreshDatabase wrapper does not perform a real outer commit.
pest()->extend(TestCase::class);

beforeEach(function (): void {
    $this->withoutVite();
    $connection = config('database.default');
    $config = config("database.connections.{$connection}");
    if (app()->configurationIsCached()
        || $connection !== 'sqlite'
        || ($config['driver'] ?? null) !== 'sqlite'
        || ($config['database'] ?? null) !== ':memory:'
        || (($config['url'] ?? null) !== null && $config['url'] !== '')
        || config('cache.default') !== 'array') {
        throw new RuntimeException('Commit fixture requires uncached configuration, sqlite :memory: and array cache.');
    }
    $database = DB::connection();
    if ($database->transactionLevel() !== 0
        || $database->select("select name from sqlite_master where type = 'table'") !== []
        || collect($database->select('pragma database_list'))->contains(fn ($row) => $row->name === 'main' && $row->file !== '')) {
        throw new RuntimeException('Commit fixture requires a fresh, unwrapped in-memory database.');
    }
    $migration = $this->artisan('migrate', ['--force' => true]);
    if (($migration instanceof PendingCommand) === false) {
        throw new RuntimeException('Expected a pending migration command.');
    }
    $migration->assertExitCode(0)->run();
    $this->seed([RoleSeeder::class, PermissionSeeder::class, SettingsSeeder::class]);
    Cache::flush();
});

function commitManager(): User
{
    $user = User::factory()->create();
    $user->givePermissionTo(PermissionsEnum::SETTINGS_MANAGE->value);

    return $user;
}

/** @param array<string, string> $values */
function commitWarmReads(TestCase $test, User $manager, string $group, array $values): void
{
    foreach ($values as $key => $value) {
        expect((string) Setting::get($key))->toBe($value);
        expect(Setting::group($group)[$key])->toBe($value);
    }
    $test->actingAs($manager)->get(route('settings'))->assertOk()->assertInertia(function ($page) use ($group, $values) {
        $page->component('Settings/Index')->has('groups', 3);
        foreach ($values as $key => $value) {
            $page->where("settings.{$group}.{$key}", $value)
                ->where("auth.settings.{$group}.{$key}", $value);
        }
    });
}

/** @return array<string, array{string, string, array<string, string|int|float>, array<string, string>, array<string, string>}> */
function commitCases(): array
{
    return [
        'general' => ['general', 'settings.general.update', [
            'business_name' => 'New name',
            'business_address' => 'New address',
            'timezone' => 'America/La_Paz',
            'date_format' => 'YYYY-MM-DD',
            'datetime_format' => 'YYYY-MM-DD HH:mm',
        ], ['business_name' => 'My Store', 'business_address' => ''], ['business_name' => 'New name', 'business_address' => 'New address']],
        'tax' => ['tax', 'settings.tax.update', ['tax_rate' => 12.5], ['tax_rate' => '0'], ['tax_rate' => '12.5']],
        'finance' => ['finance', 'settings.finance.update', ['currency' => 'EUR', 'currency_symbol' => 'EUR', 'decimal_precision' => 3],
            ['currency' => 'USD', 'currency_symbol' => '$', 'decimal_precision' => '2'],
            ['currency' => 'EUR', 'currency_symbol' => 'EUR', 'decimal_precision' => '3']],
    ];
}

it('ignores stale legacy entries across all reads after the real web commit', function (string $group, string $route, array $payload, array $old, array $new): void {
    $manager = commitManager();
    commitWarmReads($this, $manager, $group, $old);
    $staleGroup = [];
    $staleShared = [];
    foreach ($new as $key => $value) {
        Cache::forever("settings.{$key}", 'stale');
        $staleGroup[$key] = 'stale';
        $staleShared[] = ['key' => $key, 'value' => 'stale'];
    }
    Cache::forever("settings.group.{$group}", $staleGroup);
    Cache::forever('settings', [$group => $staleShared]);
    $unrelated = Setting::query()->where('key', 'expiry_alert_days')->value('value');
    expect(DB::transactionLevel())->toBe(0);
    $this->actingAs($manager)->put(route($route), $payload)->assertRedirect(route('settings'))->assertSessionHasNoErrors();
    expect(DB::transactionLevel())->toBe(0);
    commitWarmReads($this, $manager, $group, $new);
    foreach ($new as $key => $value) {
        expect(Cache::get("settings.{$key}"))->toBe('stale');
    }
    expect(Cache::get("settings.group.{$group}"))->toBe($staleGroup)
        ->and(Cache::get('settings'))->toBe([$group => $staleShared])
        ->and(Setting::query()->where('key', 'expiry_alert_days')->value('value'))->toBe($unrelated);
})->with(commitCases());

it('reads tentative values within the enclosing web transaction and committed values afterward', function (string $group, string $route, array $payload, array $old, array $new): void {
    $manager = commitManager();
    commitWarmReads($this, $manager, $group, $old);
    expect(DB::transactionLevel())->toBe(0);
    DB::transaction(function () use ($manager, $group, $route, $payload, $new): void {
        $this->actingAs($manager)->put(route($route), $payload)->assertRedirect(route('settings'))->assertSessionHasNoErrors();
        foreach ($new as $key => $value) {
            expect((string) Setting::get($key))->toBe($value)
                ->and(Setting::group($group)[$key])->toBe($value);
        }
    });
    expect(DB::transactionLevel())->toBe(0);
    commitWarmReads($this, $manager, $group, $new);
})->with(commitCases());

it('rolls back a failed web write and permits an ordinary retry', function (string $group, string $route, array $payload, array $old, array $new, string $failingKey, ?string $earlierKey): void {
    $manager = commitManager();
    commitWarmReads($this, $manager, $group, $old);
    $before = Setting::query()->orderBy('key')->pluck('value', 'key')->all();
    $priorAttempted = false;
    DB::listen(function (QueryExecuted $query) use ($earlierKey, $new, &$priorAttempted): void {
        if ($earlierKey !== null && preg_match('/^\s*update\b.*settings/i', $query->sql) === 1
            && DB::table('settings')->where('key', $earlierKey)->value('value') === $new[$earlierKey]) {
            $priorAttempted = true;
        }
    });
    $trigger = match ($failingKey) {
        'business_address' => "CREATE TRIGGER fail_setting_write BEFORE UPDATE ON settings WHEN OLD.key = 'business_address' BEGIN SELECT RAISE(ABORT, 'fixture write failure'); END",
        'tax_rate' => "CREATE TRIGGER fail_setting_write BEFORE UPDATE ON settings WHEN OLD.key = 'tax_rate' BEGIN SELECT RAISE(ABORT, 'fixture write failure'); END",
        'currency_symbol' => "CREATE TRIGGER fail_setting_write BEFORE UPDATE ON settings WHEN OLD.key = 'currency_symbol' BEGIN SELECT RAISE(ABORT, 'fixture write failure'); END",
        default => throw new InvalidArgumentException('Unexpected fixture setting.'),
    };
    DB::unprepared($trigger);
    expect(DB::transactionLevel())->toBe(0);
    $this->withoutExceptionHandling();
    $response = null;
    $failure = null;
    try {
        $response = $this->actingAs($manager)->from(route('settings'))->put(route($route), $payload);
    } catch (Throwable $exception) {
        $failure = $exception;
    }
    if ($failure === null) {
        expect($response->isServerError() || ($response->isRedirect() && session()->has('errors')))->toBeTrue();
    }
    if ($earlierKey !== null) {
        expect($priorAttempted)->toBeTrue();
    }
    expect(DB::transactionLevel())->toBe(0)
        ->and(Setting::query()->orderBy('key')->pluck('value', 'key')->all())->toBe($before);
    commitWarmReads($this, $manager, $group, $old);
    DB::unprepared('DROP TRIGGER fail_setting_write');
    $this->actingAs($manager)->put(route($route), $payload)->assertRedirect(route('settings'))->assertSessionHasNoErrors();
    commitWarmReads($this, $manager, $group, $new);
})->with([
    'general second write' => [...commitCases()['general'], 'business_address', 'business_name'],
    'tax single write' => [...commitCases()['tax'], 'tax_rate', null],
    'finance second write' => [...commitCases()['finance'], 'currency_symbol', 'currency'],
]);

it('publishes installation settings only after a real commit', function (): void {
    $manager = commitManager();
    commitWarmReads($this, $manager, 'general', ['business_name' => 'My Store']);
    expect(DB::transactionLevel())->toBe(0);
    app(InstallationService::class)->installPharmacySpanish([
        'business_name' => 'Installed name', 'first_name' => 'Setup', 'last_name' => 'Admin',
        'username' => 'setup-admin', 'email' => 'setup@example.test', 'password' => 'password',
    ]);
    expect(DB::transactionLevel())->toBe(0);
    commitWarmReads($this, $manager, 'general', ['business_name' => 'Installed name']);
});

it('does not publish the installation name when a later provisioning step rolls back', function (): void {
    $manager = commitManager();
    $existing = User::factory()->create(['email' => 'taken@example.test']);
    commitWarmReads($this, $manager, 'general', ['business_name' => 'My Store']);
    $before = Setting::query()->orderBy('key')->pluck('value', 'key')->all();
    $attempted = false;
    DB::listen(function (QueryExecuted $query) use (&$attempted): void {
        if (preg_match('/^\s*update\b.*settings/i', $query->sql) === 1
            && in_array('Tentative name', $query->bindings, true)) {
            $attempted = true;
        }
    });
    expect(DB::transactionLevel())->toBe(0);
    expect(fn () => app(InstallationService::class)->installPharmacySpanish([
        'business_name' => 'Tentative name', 'first_name' => 'Setup', 'last_name' => 'Admin',
        'username' => 'setup-admin', 'email' => $existing->email, 'password' => 'password',
    ]))->toThrow(QueryException::class, 'UNIQUE constraint failed: users.email');
    expect($attempted)->toBeTrue()
        ->and(DB::transactionLevel())->toBe(0)
        ->and(Setting::query()->orderBy('key')->pluck('value', 'key')->all())->toBe($before);
    commitWarmReads($this, $manager, 'general', ['business_name' => 'My Store']);
});

it('reads tentative settings in the writing transaction and the committed value after rollback', function (): void {
    $manager = commitManager();
    expect(DB::transactionLevel())->toBe(0);
    Setting::set('business_name', 'Committed name');
    commitWarmReads($this, $manager, 'general', ['business_name' => 'Committed name']);

    DB::beginTransaction();
    try {
        Setting::set('business_name', 'Tentative name');
        expect(Setting::get('business_name'))->toBe('Tentative name')
            ->and(Setting::group('general')['business_name'])->toBe('Tentative name');
        $this->actingAs($manager)->get(route('settings'))->assertOk()
            ->assertInertia(fn ($page) => $page->component('Settings/Index')
                ->where('settings.general.business_name', 'Tentative name')
                ->where('auth.settings.general.business_name', 'Tentative name'));
    } finally {
        DB::rollBack();
    }

    expect(DB::transactionLevel())->toBe(0);
    commitWarmReads($this, $manager, 'general', ['business_name' => 'Committed name']);
});

it('rolls back settings inserted by the nested setup seeder', function (): void {
    $manager = commitManager();
    Setting::query()->where('key', 'business_address')->delete();
    $before = Setting::query()->orderBy('key')->pluck('value', 'key')->all();
    commitWarmReads($this, $manager, 'general', ['business_name' => 'My Store']);
    expect(DB::transactionLevel())->toBe(0)
        ->and(Setting::query()->where('key', 'business_address')->exists())->toBeFalse();

    DB::beginTransaction();
    try {
        app(PharmacySpanishSeeder::class)->run();
        $duringManager = $manager->fresh();
        if ($duringManager === null) {
            throw new RuntimeException('Expected manager during setup transaction.');
        }
        expect(Setting::query()->where('key', 'business_address')->exists())->toBeTrue()
            ->and($duringManager->can(PermissionsEnum::SETTINGS_MANAGE->value))->toBeTrue();
    } finally {
        DB::rollBack();
    }

    $afterManager = $manager->fresh();
    if ($afterManager === null) {
        throw new RuntimeException('Expected manager after setup rollback.');
    }
    expect(DB::transactionLevel())->toBe(0)
        ->and(Setting::query()->orderBy('key')->pluck('value', 'key')->all())->toBe($before)
        ->and($afterManager->can(PermissionsEnum::SETTINGS_MANAGE->value))->toBeTrue();
    commitWarmReads($this, $manager, 'general', ['business_name' => 'My Store']);
});

it('does not use settings cache or coordination from the scoped read and write paths', function (): void {
    foreach ([
        [Setting::class, 'get'],
        [Setting::class, 'group'],
        [Setting::class, 'set'],
        [HandleInertiaRequests::class, 'share'],
        [SettingsService::class, 'updateGroup'],
        [PharmacySpanishSeeder::class, 'run'],
    ] as [$class, $method]) {
        $reflection = new ReflectionMethod($class, $method);
        $filename = $reflection->getFileName();
        if ($filename === false || ($lines = file($filename)) === false) {
            throw new RuntimeException('Unable to read settings method source.');
        }
        $source = implode('', array_slice($lines, $reflection->getStartLine() - 1, $reflection->getEndLine() - $reflection->getStartLine() + 1));
        expect($source)->not->toContain('Cache::')
            ->not->toContain('cache(')
            ->not->toContain('SettingsCacheInvalidator')
            ->not->toContain('settings.cache.coordination');
    }
});
