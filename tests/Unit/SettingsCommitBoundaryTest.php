<?php

declare(strict_types=1);

use App\Enums\PermissionsEnum;
use App\Models\Setting;
use App\Models\User;
use App\Services\InstallationService;
use Database\Seeders\InitialData\PharmacySpanishSeeder;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\RoleSeeder;
use Database\Seeders\SettingsSeeder;
use Illuminate\Cache\Events\KeyForgotten;
use Illuminate\Cache\Events\KeyWritten;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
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
            'timezone' => 'UTC',
            'date_format' => 'YYYY-MM-DD',
            'datetime_format' => 'YYYY-MM-DD HH:mm',
        ], ['business_name' => 'My Store', 'business_address' => ''], ['business_name' => 'New name', 'business_address' => 'New address']],
        'tax' => ['tax', 'settings.tax.update', ['tax_rate' => 12.5], ['tax_rate' => '0'], ['tax_rate' => '12.5']],
        'finance' => ['finance', 'settings.finance.update', ['currency' => 'EUR', 'currency_symbol' => 'EUR', 'decimal_precision' => 3],
            ['currency' => 'USD', 'currency_symbol' => '$', 'decimal_precision' => '2'],
            ['currency' => 'EUR', 'currency_symbol' => 'EUR', 'decimal_precision' => '3']],
    ];
}

it('refreshes warm per-key, group, direct and shared reads after the real web commit', function (string $group, string $route, array $payload, array $old, array $new): void {
    $manager = commitManager();
    commitWarmReads($this, $manager, $group, $old);
    $unrelated = Setting::query()->where('key', 'expiry_alert_days')->value('value');
    expect(DB::transactionLevel())->toBe(0);
    $this->actingAs($manager)->put(route($route), $payload)->assertRedirect(route('settings'))->assertSessionHasNoErrors();
    expect(DB::transactionLevel())->toBe(0);
    commitWarmReads($this, $manager, $group, $new);
    expect(Setting::query()->where('key', 'expiry_alert_days')->value('value'))->toBe($unrelated);
})->with(commitCases());

it('keeps warm caches unchanged until the enclosing web transaction commits', function (string $group, string $route, array $payload, array $old, array $new): void {
    $manager = commitManager();
    commitWarmReads($this, $manager, $group, $old);
    expect(DB::transactionLevel())->toBe(0);
    DB::transaction(function () use ($manager, $group, $route, $payload, $old): void {
        $this->actingAs($manager)->put(route($route), $payload)->assertRedirect(route('settings'))->assertSessionHasNoErrors();
        foreach ($old as $key => $value) {
            expect((string) Setting::get($key))->toBe($value)
                ->and(Setting::group($group)[$key])->toBe($value);
        }
        $shared = Cache::get('settings');
        if (is_array($shared) === false || isset($shared[$group]) === false || is_array($shared[$group]) === false) {
            throw new RuntimeException('Expected the warmed shared settings group.');
        }
        foreach ($old as $key => $value) {
            $setting = collect($shared[$group])->firstWhere('key', $key);
            if (is_array($setting) === false || array_key_exists('value', $setting) === false) {
                throw new RuntimeException('Expected the warmed shared setting.');
            }
            expect($setting['value'])->toBe($value);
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

it('does not publish tentative settings into a cold shared cache before rollback', function (): void {
    $manager = commitManager();
    expect(DB::transactionLevel())->toBe(0);
    Setting::set('business_name', 'Committed name');
    commitWarmReads($this, $manager, 'general', ['business_name' => 'Committed name']);

    DB::beginTransaction();
    try {
        Setting::set('business_name', 'Tentative name');
        Cache::forget('settings');
        $this->actingAs($manager)->get(route('settings'))->assertOk()
            ->assertInertia(fn ($page) => $page->component('Settings/Index'));
    } finally {
        DB::rollBack();
    }

    expect(DB::transactionLevel())->toBe(0)
        ->and(json_encode(Cache::get('settings')))->not->toContain('Tentative name');
    commitWarmReads($this, $manager, 'general', ['business_name' => 'Committed name']);
});

it('defers the setup seeder shared settings eviction until the outer transaction commits', function (): void {
    $manager = commitManager();
    commitWarmReads($this, $manager, 'general', ['business_name' => 'My Store']);
    $before = Cache::get('settings');
    expect($before)->not->toBeNull()
        ->and(DB::transactionLevel())->toBe(0);

    DB::beginTransaction();
    try {
        app(PharmacySpanishSeeder::class)->run();
        $during = Cache::get('settings');
    } finally {
        DB::rollBack();
    }

    expect(DB::transactionLevel())->toBe(0)
        ->and($during)->toBe($before)
        ->and(Cache::get('settings'))->toBe($before);
    commitWarmReads($this, $manager, 'general', ['business_name' => 'My Store']);
});

it('coordinates cold settings cache fills and committed evictions with the same mutex', function (): void {
    $manager = commitManager();
    $probe = static function (): bool {
        $lock = Cache::lock('settings.cache.coordination', 30);
        $acquired = $lock->get();
        if ($acquired) {
            $lock->release();
        }

        return $acquired;
    };
    expect($probe())->toBeTrue()
        ->and(DB::transactionLevel())->toBe(0);

    $keys = [
        'key' => 'settings.business_name',
        'group' => 'settings.group.general',
        'shared' => 'settings',
    ];
    $observed = new class
    {
        public ?string $phase = null;

        /** @var array<string, list<bool>> */
        public array $lookups = [];

        /** @var array<string, list<bool>> */
        public array $writes = [];

        /** @var array<string, list<array{available: bool, level: int}>> */
        public array $evictions = [];

        public bool $observeEvictions = false;
    };
    DB::listen(function (QueryExecuted $query) use ($observed, $probe): void {
        if ($observed->phase !== null && preg_match('/^\s*select\b.*\bsettings\b/i', $query->sql) === 1) {
            $observed->lookups[$observed->phase][] = $probe();
        }
    });
    Event::listen(KeyWritten::class, function (KeyWritten $event) use ($observed, $keys, $probe): void {
        if ($observed->phase !== null && $event->key === $keys[$observed->phase]) {
            $observed->writes[$observed->phase][] = $probe();
            $observed->phase = null;
        }
    });
    Event::listen(KeyForgotten::class, function (KeyForgotten $event) use ($observed, $keys, $probe): void {
        if ($observed->observeEvictions && in_array($event->key, $keys, true)) {
            $observed->evictions[$event->key][] = ['available' => $probe(), 'level' => DB::transactionLevel()];
        }
    });

    foreach ($keys as $key) {
        Cache::forget($key);
    }
    $observed->phase = 'key';
    expect(Setting::get('business_name'))->toBe('My Store');
    $observed->phase = 'group';
    expect(Setting::group('general')['business_name'])->toBe('My Store');
    $observed->phase = 'shared';
    $this->actingAs($manager)->get(route('settings'))->assertOk()
        ->assertInertia(fn ($page) => $page->where('auth.settings.general.business_name', 'My Store'));
    expect($observed->phase)->toBeNull();
    foreach (array_keys($keys) as $domain) {
        expect($observed->lookups[$domain] ?? [])->not->toBeEmpty()
            ->and($observed->lookups[$domain])->each->toBeFalse()
            ->and($observed->writes[$domain] ?? [])->not->toBeEmpty()
            ->and($observed->writes[$domain])->each->toBeFalse();
    }

    $observed->observeEvictions = true;
    DB::transaction(function () use ($observed): void {
        Setting::set('business_name', 'Committed name');
        expect($observed->evictions)->toBeEmpty();
    });
    $observed->observeEvictions = false;
    foreach ($keys as $key) {
        expect($observed->evictions[$key] ?? [])->not->toBeEmpty();
        foreach ($observed->evictions[$key] as $event) {
            expect($event)->toBe(['available' => false, 'level' => 0]);
        }
    }
    expect($probe())->toBeTrue();
    commitWarmReads($this, $manager, 'general', ['business_name' => 'Committed name']);
});
