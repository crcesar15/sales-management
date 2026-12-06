<?php

declare(strict_types=1);

use Illuminate\Contracts\Console\Kernel;
use Illuminate\Database\Connection;
use Illuminate\Database\Events\MigrationsEnded;
use Illuminate\Database\Events\MigrationsStarted;
use Illuminate\Foundation\Application;
use PHPUnit\Framework\Assert;

/** @return array<string, array<int, string>> */
function cat01FenceGrants(Connection $connection): array
{
    $result = [];
    foreach ($connection->select('SHOW GRANTS') as $row) {
        $grant = implode(' ', (array) $row);
        if (preg_match('/^GRANT (.+) ON (.+) TO /i', $grant, $matches) !== 1
            || mb_stripos($grant, 'WITH GRANT OPTION') !== false) {
            throw new RuntimeException('CAT-01 fence fixture rejected grants or roles.');
        }
        $privileges = array_merge($result[$matches[2]] ?? [], explode(', ', mb_strtoupper($matches[1])));
        sort($privileges);
        $result[$matches[2]] = $privileges;
    }
    ksort($result);

    return $result;
}

/** @return array<string, mixed> */
function cat01FenceSnapshot(Connection $connection): array
{
    $snapshot = [];
    foreach (['products', 'product_variants', 'brands', 'measurement_units', 'categories', 'category_product', 'migrations', 'activity_log'] as $table) {
        $snapshot[$table] = $connection->table($table)->get()->toArray();
    }
    $snapshot['indexes'] = $connection->select('SELECT TABLE_NAME, INDEX_NAME, NON_UNIQUE, SEQ_IN_INDEX, COLUMN_NAME FROM information_schema.statistics WHERE table_schema = DATABASE() ORDER BY TABLE_NAME, INDEX_NAME, SEQ_IN_INDEX');

    return $snapshot;
}

/** @return array{Application, Connection} */
function cat01FenceBoot(): array
{
    if (getenv('CAT01_MYSQL_FENCE') !== '1') {
        Assert::markTestSkipped('Explicit disposable MySQL fence opt-in required.');
    }

    $root = getcwd();
    $socket = getenv('DB_SOCKET');
    $reader = getenv('CAT01_PREFLIGHT_USERNAME');
    $readerPassword = getenv('CAT01_PREFLIGHT_PASSWORD');
    $activator = getenv('DB_USERNAME');
    $activatorPassword = getenv('DB_PASSWORD');
    if ($root === false || getenv('APP_ENV') !== 'testing'
        || getenv('DB_CONNECTION') !== 'mysql' || getenv('DB_DATABASE') !== 'cat01_fence_trial'
        || getenv('DATABASE_URL') !== false || getenv('APP_CONFIG_CACHE') !== false
        || getenv('SESSION_DRIVER') !== 'array' || getenv('CACHE_DRIVER') !== 'array'
        || getenv('QUEUE_CONNECTION') !== 'sync'
        || is_string($reader) === false || $reader === '' || is_string($readerPassword) === false || $readerPassword === ''
        || is_string($activator) === false || $activator === '' || $activator === $reader
        || is_string($activatorPassword) === false || $activatorPassword === ''
        || is_string($socket) === false
        || preg_match('~^/tmp/opencode/cat01-mysql-fence\.[A-Za-z0-9]+/mysql\.sock$~D', $socket) !== 1
        || is_dir(dirname($socket)) === false || is_link(dirname($socket))
        || realpath(dirname($socket)) !== dirname($socket)
        || function_exists('posix_geteuid') === false || fileowner(dirname($socket)) !== posix_geteuid()
        || (fileperms(dirname($socket)) & 0077) !== 0
        || file_exists($socket) === false || is_link($socket) || filetype($socket) !== 'socket'
        || file_exists($root . '/.env') || file_exists($root . '/.env.testing')
        || file_exists($root . '/bootstrap/cache/config.php')) {
        throw new RuntimeException('CAT-01 fence fixture rejected the process environment.');
    }

    require_once $root . '/vendor/autoload.php';
    $app = require $root . '/bootstrap/app.php';
    $app->make(Kernel::class)->bootstrap();
    $config = $app['config'];
    $mysql = $config->get('database.connections.mysql');
    if (realpath($app->basePath()) !== $root || $app->environment('testing') === false
        || $app->configurationIsCached() || $config->get('database.default') !== 'mysql'
        || is_array($mysql) === false || ($mysql['driver'] ?? null) !== 'mysql'
        || ($mysql['unix_socket'] ?? null) !== $socket
        || ($mysql['database'] ?? null) !== 'cat01_fence_trial'
        || ($mysql['url'] ?? null) !== null || isset($mysql['read']) || isset($mysql['write'])
        || $config->get('session.driver') !== 'array' || $config->get('cache.default') !== 'array'
        || $config->get('queue.default') !== 'sync') {
        throw new RuntimeException('CAT-01 fence fixture rejected effective configuration.');
    }

    $db = $app['db']->connection('mysql');
    $mysql['username'] = $reader;
    $mysql['password'] = $readerPassword;
    $config->set('database.connections.catalog_preflight', $mysql);
    $read = $app['db']->connection('catalog_preflight');
    $query = 'SELECT @@server_uuid AS uuid, @@skip_networking AS offline, @@datadir AS directory, DATABASE() AS schema_name, CONNECTION_ID() AS session_id, CURRENT_USER() AS account, @@global.read_only AS read_only, @@global.super_read_only AS super_read_only';
    $writerState = $db->selectOne($query);
    $readerState = $read->selectOne($query);
    foreach ([$writerState, $readerState] as $state) {
        if ($state === null || (int) $state->offline !== 1
            || $state->directory !== dirname($socket) . '/data/'
            || $state->schema_name !== 'cat01_fence_trial'
            || is_string($state->uuid) === false || $state->uuid === ''
            || (int) $state->read_only !== 1 || (int) $state->super_read_only !== 0) {
            throw new RuntimeException('CAT-01 fence fixture rejected the MySQL target or mode.');
        }
    }
    if ($writerState->uuid !== $readerState->uuid || $writerState->session_id === $readerState->session_id
        || $writerState->account !== $activator . '@localhost'
        || $readerState->account !== $reader . '@localhost'
        || cat01FenceGrants($read) !== [
            '*.*' => ['USAGE'],
            '`cat01_fence_trial`.*' => ['SELECT'],
        ]
        || cat01FenceGrants($db) !== [
            '*.*' => ['CONNECTION_ADMIN', 'USAGE'],
            '`cat01_fence_trial`.*' => ['SELECT'],
            '`cat01_fence_trial`.`migrations`' => ['INSERT'],
            '`cat01_fence_trial`.`product_variants`' => ['ALTER', 'CREATE', 'INDEX', 'INSERT', 'UPDATE'],
            '`cat01_fence_trial`.`products`' => ['ALTER', 'CREATE', 'INDEX', 'INSERT', 'UPDATE'],
        ]) {
        throw new RuntimeException('CAT-01 fence fixture rejected identities or effective grants.');
    }
    if ($read->table('products')->count() !== 0 || $read->table('product_variants')->count() !== 0) {
        throw new RuntimeException('CAT-01 fence fixture requires an empty catalog.');
    }

    return [$app, $read];
}

test('activation fails closed without independently inspectable writer supervision', function () {
    [$app, $read] = cat01FenceBoot();
    $readerPassword = (string) getenv('CAT01_PREFLIGHT_PASSWORD');
    $activatorPassword = (string) getenv('DB_PASSWORD');
    $before = cat01FenceSnapshot($read);
    $migrationStarted = false;
    $app['events']->listen(MigrationsStarted::class, function () use (&$migrationStarted): void {
        $migrationStarted = true;
    });
    $kernel = $app->make(Kernel::class);
    $exit = $kernel->call('catalog:activate-identity', ['--read-connection' => 'catalog_preflight']);
    $output = $kernel->output();

    expect($exit)->not->toBe(0)
        ->and($output)->toContain('writer_fence_unverified')
        ->not->toContain($readerPassword)
        ->not->toContain($activatorPassword)
        ->and($migrationStarted)->toBeFalse()
        ->and(cat01FenceSnapshot($read))->toEqual($before)
        ->and((int) $read->selectOne('SELECT @@global.read_only AS mode')->mode)->toBe(1);
});

function cat01FenceRequireSupervisorSocket(): void
{
    $socket = getenv('CAT01_FENCE_SUPERVISOR_SOCKET');
    $mysqlSocket = getenv('DB_SOCKET');
    if (is_string($socket) === false || is_string($mysqlSocket) === false
        || dirname($socket) !== dirname($mysqlSocket) || $socket === $mysqlSocket
        || is_link($socket) || file_exists($socket) === false || filetype($socket) !== 'socket') {
        throw new RuntimeException('CAT-01 fence fixture requires the runner supervisor socket.');
    }
}

function cat01FenceAssertActivated(Connection $read): void
{
    $rows = $read->select('SELECT INDEX_NAME, NON_UNIQUE, SEQ_IN_INDEX, COLUMN_NAME FROM information_schema.statistics WHERE table_schema = DATABASE() AND INDEX_NAME IN (?, ?, ?, ?) ORDER BY INDEX_NAME, SEQ_IN_INDEX', [
        'products_brand_normalized_name_unique', 'product_variants_identifier_key_unique',
        'product_variants_barcode_key_unique', 'product_variants_identifier_unique',
    ]);
    $indexes = [];
    foreach ($rows as $row) {
        $indexes[$row->INDEX_NAME][] = [(int) $row->NON_UNIQUE, (int) $row->SEQ_IN_INDEX, $row->COLUMN_NAME];
    }
    ksort($indexes);
    expect($indexes)->toBe([
        'product_variants_barcode_key_unique' => [[0, 1, 'barcode_key']],
        'product_variants_identifier_key_unique' => [[0, 1, 'identifier_key']],
        'products_brand_normalized_name_unique' => [[0, 1, 'brand_id'], [0, 2, 'normalized_name']],
    ])->and($read->table('migrations')->where('migration', '2026_12_04_120100_enforce_catalog_identity_keys')->count())->toBe(1);
}

function cat01FenceRequireUnactivated(Connection $read): void
{
    if ($read->table('migrations')->where('migration', '2026_12_04_120100_enforce_catalog_identity_keys')->exists()
        || (int) $read->selectOne("SELECT COUNT(*) AS total FROM information_schema.statistics WHERE table_schema = DATABASE() AND INDEX_NAME IN ('products_brand_normalized_name_unique', 'product_variants_identifier_key_unique', 'product_variants_barcode_key_unique')")->total !== 0) {
        throw new RuntimeException('CAT-01 fence fixture requires the unactivated schema.');
    }
}

test('activation succeeds with independently supervised writer fence', function () {
    [$app, $read] = cat01FenceBoot();
    cat01FenceRequireSupervisorSocket();
    cat01FenceRequireUnactivated($read);
    $started = false;
    $ended = false;
    $app['events']->listen(MigrationsStarted::class, function () use (&$started): void {
        $started = true;
    });
    $app['events']->listen(MigrationsEnded::class, function () use (&$ended): void {
        $ended = true;
    });
    $kernel = $app->make(Kernel::class);
    $exit = $kernel->call('catalog:activate-identity', ['--read-connection' => 'catalog_preflight']);

    expect($exit)->toBe(0)->and($started)->toBeTrue()->and($ended)->toBeTrue();
    cat01FenceAssertActivated($read);
    expect((int) $read->selectOne('SELECT @@global.read_only AS mode')->mode)->toBe(1);
});

test('activation rejects supervisor evidence for a different target', function () {
    [$app, $read] = cat01FenceBoot();
    cat01FenceRequireSupervisorSocket();
    cat01FenceRequireUnactivated($read);
    $before = cat01FenceSnapshot($read);
    $started = false;
    $app['events']->listen(MigrationsStarted::class, function () use (&$started): void {
        $started = true;
    });
    $kernel = $app->make(Kernel::class);
    $exit = $kernel->call('catalog:activate-identity', ['--read-connection' => 'catalog_preflight']);

    expect($exit)->not->toBe(0)
        ->and($kernel->output())->toContain('writer_fence_unverified')
        ->not->toContain((string) getenv('CAT01_PREFLIGHT_PASSWORD'))
        ->not->toContain((string) getenv('DB_PASSWORD'))
        ->and($started)->toBeFalse()
        ->and(cat01FenceSnapshot($read))->toEqual($before)
        ->and((int) $read->selectOne('SELECT @@global.read_only AS mode')->mode)->toBe(1);
});

test('activation withholds success when supervision is lost after migration', function () {
    [$app, $read] = cat01FenceBoot();
    cat01FenceRequireSupervisorSocket();
    cat01FenceRequireUnactivated($read);
    $ended = false;
    $app['events']->listen(MigrationsEnded::class, function () use (&$ended): void {
        $ended = true;
    });
    $kernel = $app->make(Kernel::class);
    $exit = $kernel->call('catalog:activate-identity', ['--read-connection' => 'catalog_preflight']);

    expect($exit)->not->toBe(0)
        ->and($kernel->output())->toContain('writer_fence_unverified')
        ->not->toContain((string) getenv('CAT01_PREFLIGHT_PASSWORD'))
        ->not->toContain((string) getenv('DB_PASSWORD'))
        ->and($ended)->toBeTrue();
    cat01FenceAssertActivated($read);
    expect((int) $read->selectOne('SELECT @@global.read_only AS mode')->mode)->toBe(1);
});
