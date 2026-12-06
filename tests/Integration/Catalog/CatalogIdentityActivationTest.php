<?php

declare(strict_types=1);

use App\Models\Brand;
use App\Models\Category;
use App\Models\MeasurementUnit;
use App\Models\Product;
use App\Models\ProductVariant;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Database\Connection;
use Illuminate\Database\Events\MigrationsEnded;
use Illuminate\Database\Events\MigrationsStarted;
use Illuminate\Foundation\Application;
use PHPUnit\Framework\Assert;

/** @return array{Application, Connection} */
function cat01ActivationBoot(): array
{
    $root = getcwd();
    $socket = getenv('DB_SOCKET');
    $reader = getenv('CAT01_PREFLIGHT_USERNAME');
    $password = getenv('CAT01_PREFLIGHT_PASSWORD');
    $fixtureUser = getenv('CAT01_FIXTURE_USERNAME');
    $fixturePassword = getenv('CAT01_FIXTURE_PASSWORD');
    if ($root === false
        || getenv('CAT01_MYSQL_ACTIVATION') !== '1'
        || getenv('APP_ENV') !== 'testing'
        || getenv('DB_CONNECTION') !== 'mysql'
        || getenv('DB_DATABASE') !== 'cat01_guard_trial'
        || getenv('DATABASE_URL') !== false
        || getenv('APP_CONFIG_CACHE') !== false
        || getenv('SESSION_DRIVER') !== 'array'
        || getenv('CACHE_DRIVER') !== 'array'
        || getenv('QUEUE_CONNECTION') !== 'sync'
        || ! is_string($reader) || $reader === ''
        || ! is_string($password) || $password === ''
        || ! is_string($fixtureUser) || $fixtureUser === ''
        || ! is_string($fixturePassword) || $fixturePassword === ''
        || $fixtureUser === $reader
        || $fixtureUser === getenv('DB_USERNAME')
        || ! is_string($socket)
        || preg_match('~^/tmp/opencode/cat01-mysql-guard\.[A-Za-z0-9]+/mysql\.sock$~D', $socket) !== 1
        || ! is_dir(dirname($socket)) || is_link(dirname($socket))
        || realpath(dirname($socket)) !== dirname($socket)
        || ! function_exists('posix_geteuid')
        || fileowner(dirname($socket)) !== posix_geteuid()
        || (fileperms(dirname($socket)) & 0077) !== 0
        || ! file_exists($socket) || is_link($socket) || filetype($socket) !== 'socket'
        || file_exists($root . '/.env') || file_exists($root . '/.env.testing')
        || file_exists($root . '/bootstrap/cache/config.php')) {
        throw new RuntimeException('CAT-01 activation fixture rejected the process environment.');
    }

    require_once $root . '/vendor/autoload.php';
    $app = require $root . '/bootstrap/app.php';
    $app->make(Kernel::class)->bootstrap();
    $config = $app['config'];
    $mysql = $config->get('database.connections.mysql');
    if (realpath($app->basePath()) !== $root || ! $app->environment('testing')
        || $app->configurationIsCached()
        || $config->get('database.default') !== 'mysql'
        || ! is_array($mysql)
        || ($mysql['driver'] ?? null) !== 'mysql'
        || ($mysql['unix_socket'] ?? null) !== $socket
        || ($mysql['database'] ?? null) !== 'cat01_guard_trial'
        || ($mysql['url'] ?? null) !== null
        || isset($mysql['read']) || isset($mysql['write'])
        || $config->get('session.driver') !== 'array'
        || $config->get('cache.default') !== 'array'
        || $config->get('queue.default') !== 'sync') {
        throw new RuntimeException('CAT-01 activation fixture rejected effective configuration.');
    }

    $connection = $app['db']->connection('mysql');
    cat01ActivationVerifyServer($connection, $socket);
    $mysql['username'] = $reader;
    $mysql['password'] = $password;
    $config->set('database.connections.catalog_preflight', $mysql);
    try {
        $readConnection = $app['db']->connection('catalog_preflight');
        cat01ActivationVerifyServer($readConnection, $socket);
        $grants = $readConnection->select('SHOW GRANTS');
    } catch (Throwable) {
        throw new RuntimeException('CAT-01 activation fixture could not verify the read connection.');
    }
    $grantText = implode("\n", array_map(static fn (object $grant): string => implode(' ', (array) $grant), $grants));
    if (preg_match('/GRANT SELECT ON `cat01_guard_trial`\\.\\*/i', $grantText) !== 1
        || preg_match('/GRANT (?!USAGE ON \\*\\.\\*|SELECT ON `cat01_guard_trial`\\.\\*)/i', $grantText)
        || mb_stripos($grantText, 'WITH GRANT OPTION') !== false) {
        throw new RuntimeException('CAT-01 activation fixture requires a SELECT-only reader.');
    }

    $mysql['username'] = $fixtureUser;
    $mysql['password'] = $fixturePassword;
    $config->set('database.connections.catalog_fixture', $mysql);
    cat01ActivationVerifyServer($app['db']->connection('catalog_fixture'), $socket);

    return [$app, $connection];
}

function cat01ActivationFixture(Application $app, Closure $setup): mixed
{
    $original = $app['config']->get('database.default');
    $app['db']->setDefaultConnection('catalog_fixture');
    try {
        return $setup($app['db']->connection('catalog_fixture'));
    } finally {
        $app['db']->setDefaultConnection($original);
    }
}

function cat01ActivationVerifyServer(Connection $connection, string $socket): void
{
    $server = $connection->selectOne('SELECT @@skip_networking AS offline, @@datadir AS directory, DATABASE() AS schema_name');
    if ($server === null || (int) $server->offline !== 1
        || $server->directory !== dirname($socket) . '/data/'
        || $server->schema_name !== 'cat01_guard_trial') {
        throw new RuntimeException('CAT-01 activation fixture rejected the MySQL target.');
    }
}

test('blocks activation when a historical product has only a retired category', function () {
    if (getenv('CAT01_MYSQL_ACTIVATION') !== '1') {
        Assert::markTestSkipped('Explicit disposable MySQL activation opt-in required.');
    }

    [$app, $db] = cat01ActivationBoot();
    if ($db->table('products')->count() !== 0) {
        throw new RuntimeException('CAT-01 activation fixture requires an empty product catalog.');
    }
    [$product, $category] = cat01ActivationFixture($app, function (Connection $fixture): array {
        $brand = Brand::factory()->create();
        $unit = MeasurementUnit::factory()->create();
        $category = Category::factory()->create();
        $product = Product::factory()->create([
            'name' => 'CAT01 synthetic retired category',
            'brand_id' => $brand->id,
            'measurement_unit_id' => $unit->id,
        ]);
        $product->categories()->attach($category);
        $category->delete();
        $fixture->table('products')->where('id', $product->id)->update(['normalized_name' => null]);

        return [$product, $category];
    });

    $tables = ['products', 'product_variants', 'categories', 'category_product', 'migrations', 'activity_log'];
    $before = [];
    foreach ($tables as $table) {
        $before[$table] = $db->table($table)->get()->toArray();
    }
    $indexes = $db->select('SELECT TABLE_NAME, INDEX_NAME, NON_UNIQUE, SEQ_IN_INDEX, COLUMN_NAME FROM information_schema.statistics WHERE table_schema = DATABASE() ORDER BY TABLE_NAME, INDEX_NAME, SEQ_IN_INDEX');
    expect($db->table('products')->where('id', $product->id)->value('normalized_name'))->toBeNull()
        ->and($db->table('category_product')->where('product_id', $product->id)->where('category_id', $category->id)->count())->toBe(1)
        ->and($db->table('categories')->where('id', $category->id)->whereNotNull('deleted_at')->count())->toBe(1);

    $migrationStarted = false;
    $app['events']->listen(MigrationsStarted::class, function () use (&$migrationStarted): void {
        $migrationStarted = true;
    });
    $kernel = $app->make(Kernel::class);
    $exit = $kernel->call('catalog:activate-identity', ['--read-connection' => 'catalog_preflight']);
    $output = $kernel->output();

    expect($migrationStarted)->toBeFalse()
        ->and($exit)->not->toBe(0)
        ->and($output)->toContain('products_without_live_category=1')
        ->and($output)->not->toContain($product->name)
        ->and($output)->not->toContain((string) getenv('CAT01_PREFLIGHT_PASSWORD'));
    foreach ($tables as $table) {
        expect($db->table($table)->get()->toArray())->toEqual($before[$table]);
    }
    expect($db->select('SELECT TABLE_NAME, INDEX_NAME, NON_UNIQUE, SEQ_IN_INDEX, COLUMN_NAME FROM information_schema.statistics WHERE table_schema = DATABASE() ORDER BY TABLE_NAME, INDEX_NAME, SEQ_IN_INDEX'))->toEqual($indexes);
});

/** @return array{Product, Brand, MeasurementUnit, Category} */
function cat01ActivationLiveProduct(Connection $db): array
{
    if ($db->table('products')->count() !== 0) {
        throw new RuntimeException('CAT-01 activation fixture requires an empty product catalog.');
    }
    $brand = Brand::factory()->create();
    $unit = MeasurementUnit::factory()->create();
    $category = Category::factory()->create();
    $product = Product::factory()->create([
        'name' => 'CAT01 synthetic legacy product',
        'brand_id' => $brand->id,
        'measurement_unit_id' => $unit->id,
    ]);
    $product->categories()->attach($category);
    $db->table('products')->where('id', $product->id)->update(['normalized_name' => null]);

    return [$product, $brand, $unit, $category];
}

/** @return array<string, mixed> */
function cat01ActivationSnapshot(Connection $db): array
{
    $snapshot = [];
    foreach (['products', 'product_variants', 'brands', 'measurement_units', 'categories', 'category_product', 'migrations', 'activity_log'] as $table) {
        $snapshot[$table] = $db->table($table)->get()->toArray();
    }
    $snapshot['indexes'] = $db->select('SELECT TABLE_NAME, INDEX_NAME, NON_UNIQUE, SEQ_IN_INDEX, COLUMN_NAME FROM information_schema.statistics WHERE table_schema = DATABASE() ORDER BY TABLE_NAME, INDEX_NAME, SEQ_IN_INDEX');

    return $snapshot;
}

function cat01ActivationRequireOptIn(): void
{
    if (getenv('CAT01_MYSQL_ACTIVATION') !== '1') {
        Assert::markTestSkipped('Explicit disposable MySQL activation opt-in required.');
    }
}

function cat01ActivationAssertIndexes(Connection $db): void
{
    $indexes = $db->select('SELECT INDEX_NAME, NON_UNIQUE FROM information_schema.statistics WHERE table_schema = DATABASE() AND INDEX_NAME IN (?, ?, ?, ?) GROUP BY INDEX_NAME, NON_UNIQUE', [
        'products_brand_normalized_name_unique', 'product_variants_identifier_key_unique',
        'product_variants_barcode_key_unique', 'product_variants_identifier_unique',
    ]);
    $found = [];
    foreach ($indexes as $index) {
        $found[$index->INDEX_NAME] = (int) $index->NON_UNIQUE;
    }
    expect($found)->toHaveKey('products_brand_normalized_name_unique', 0)
        ->toHaveKey('product_variants_identifier_key_unique', 0)
        ->toHaveKey('product_variants_barcode_key_unique', 0)
        ->not->toHaveKey('product_variants_identifier_unique');
}

test('activation fresh empty catalog succeeds', function () {
    cat01ActivationRequireOptIn();
    [$app, $db] = cat01ActivationBoot();
    if ($db->table('products')->count() !== 0) {
        throw new RuntimeException('CAT-01 fresh fixture requires an empty catalog.');
    }
    $kernel = $app->make(Kernel::class);
    expect($kernel->call('catalog:activate-identity', ['--read-connection' => 'catalog_preflight']))->toBe(0);
    cat01ActivationAssertIndexes($db);
});

test('activation compatible legacy reconciles keys while preserving values and links', function () {
    cat01ActivationRequireOptIn();
    [$app, $db] = cat01ActivationBoot();
    [$product, $brand, $unit, $category, $variant] = cat01ActivationFixture($app, function (Connection $fixture): array {
        [$product, $brand, $unit, $category] = cat01ActivationLiveProduct($fixture);
        $variant = ProductVariant::factory()->for($product)->create([
            'identifier' => 'Legacy-Sku', 'barcode' => 'Legacy-Barcode', 'status' => 'archived',
        ]);
        $fixture->table('product_variants')->where('id', $variant->id)->update(['identifier_key' => null, 'barcode_key' => null]);

        return [$product, $brand, $unit, $category, $variant];
    });
    $kernel = $app->make(Kernel::class);

    expect($kernel->call('catalog:activate-identity', ['--read-connection' => 'catalog_preflight']))->toBe(0);
    $row = $db->table('products')->where('id', $product->id)->firstOrFail();
    $savedVariant = $db->table('product_variants')->where('id', $variant->id)->firstOrFail();
    expect($row->name)->toBe('CAT01 synthetic legacy product')
        ->and((int) $row->brand_id)->toBe($brand->id)
        ->and((int) $row->measurement_unit_id)->toBe($unit->id)
        ->and($row->normalized_name)->toBe('cat01 synthetic legacy product')
        ->and($savedVariant->identifier)->toBe('Legacy-Sku')
        ->and($savedVariant->barcode)->toBe('Legacy-Barcode')
        ->and($savedVariant->identifier_key)->toBe('legacy-sku')
        ->and($savedVariant->barcode_key)->toBe('legacy-barcode')
        ->and($savedVariant->status)->toBe('archived')
        ->and($db->table('category_product')->where('product_id', $product->id)->where('category_id', $category->id)->count())->toBe(1);
    cat01ActivationAssertIndexes($db);
});

test('activation mixed categories warns and preserves both links', function () {
    cat01ActivationRequireOptIn();
    [$app, $db] = cat01ActivationBoot();
    [$product, $live, $retired] = cat01ActivationFixture($app, function (Connection $fixture): array {
        [$product, , , $live] = cat01ActivationLiveProduct($fixture);
        $retired = Category::factory()->create();
        $product->categories()->attach($retired);
        $retired->delete();

        return [$product, $live, $retired];
    });
    $kernel = $app->make(Kernel::class);

    expect($kernel->call('catalog:activate-identity', ['--read-connection' => 'catalog_preflight']))->toBe(0)
        ->and($kernel->output())->toContain('products_with_mixed_category_links=1')
        ->not->toContain($product->name)
        ->and($db->table('category_product')->where('product_id', $product->id)->whereIn('category_id', [$live->id, $retired->id])->count())->toBe(2);
    cat01ActivationAssertIndexes($db);
});

test('activation blocks invalid legacy catalog without writes', function (string $case, ?string $label) {
    cat01ActivationRequireOptIn();
    [$app, $db] = cat01ActivationBoot();
    $product = cat01ActivationFixture($app, function (Connection $db) use ($case): Product {
        [$product, $brand, $unit, $category] = cat01ActivationLiveProduct($db);
        if ($case === 'retired brand') {
            $brand->delete();
        } elseif ($case === 'retired unit') {
            $unit->delete();
        } elseif ($case === 'missing brand') {
            $db->table('products')->where('id', $product->id)->update(['brand_id' => null]);
        } elseif ($case === 'missing unit') {
            $db->table('products')->where('id', $product->id)->update(['measurement_unit_id' => null]);
        } elseif ($case === 'no category') {
            $product->categories()->detach();
        } elseif ($case === 'invalid name') {
            $db->table('products')->where('id', $product->id)->update(['name' => "\u{0301}"]);
        } elseif ($case === 'name collision') {
            $other = Product::factory()->create(['name' => 'CAT01 duplicate', 'brand_id' => $brand->id, 'measurement_unit_id' => $unit->id]);
            $other->categories()->attach($category);
            $db->table('products')->where('id', $other->id)->update(['name' => 'CAT01 SYNTHETIC LEGACY PRODUCT', 'normalized_name' => null]);
        } elseif ($case === 'mixed and blocker') {
            $retired = Category::factory()->create();
            $product->categories()->attach($retired);
            $retired->delete();
            $unit->delete();
        }

        return $product;
    });

    $before = cat01ActivationSnapshot($db);
    $migrationStarted = false;
    $app['events']->listen(MigrationsStarted::class, function () use (&$migrationStarted): void {
        $migrationStarted = true;
    });
    $kernel = $app->make(Kernel::class);
    $exit = $kernel->call('catalog:activate-identity', ['--read-connection' => 'catalog_preflight']);
    $output = $kernel->output();
    expect($exit)->not->toBe(0)
        ->and($migrationStarted)->toBeFalse()
        ->and($output)->not->toContain($product->name)
        ->and(cat01ActivationSnapshot($db))->toEqual($before);
    if ($label !== null) {
        expect($output)->toContain($label . '=1');
    }
    if ($case === 'mixed and blocker') {
        expect($output)->toContain('products_with_mixed_category_links=1');
    }
})->with([
    'retired brand' => ['retired brand', 'products_without_live_brand'],
    'retired unit' => ['retired unit', 'products_without_live_base_unit'],
    'missing brand' => ['missing brand', 'products_without_live_brand'],
    'missing unit' => ['missing unit', 'products_without_live_base_unit'],
    'no category' => ['no category', 'products_without_live_category'],
    'empty normalized name' => ['invalid name', null],
    'normalized name collision' => ['name collision', null],
    'mixed warning and blocker' => ['mixed and blocker', 'products_without_live_base_unit'],
]);

test('activation rejects a privileged preflight connection without writes', function () {
    cat01ActivationRequireOptIn();
    [$app, $db] = cat01ActivationBoot();
    cat01ActivationFixture($app, fn (Connection $fixture) => cat01ActivationLiveProduct($fixture));
    $before = cat01ActivationSnapshot($db);
    $migrationStarted = false;
    $app['events']->listen(MigrationsStarted::class, function () use (&$migrationStarted): void {
        $migrationStarted = true;
    });
    $kernel = $app->make(Kernel::class);
    expect($kernel->call('catalog:activate-identity', ['--read-connection' => 'mysql']))->not->toBe(0)
        ->and($migrationStarted)->toBeFalse()
        ->and(cat01ActivationSnapshot($db))->toEqual($before);
});

test('activation refuses a competing activation mutex without writes', function () {
    cat01ActivationRequireOptIn();
    [$app, $db] = cat01ActivationBoot();
    cat01ActivationFixture($app, fn (Connection $fixture) => cat01ActivationLiveProduct($fixture));
    $app['config']->set('database.connections.catalog_mutex_holder', $app['config']->get('database.connections.mysql'));
    $holder = $app['db']->connection('catalog_mutex_holder');
    cat01ActivationVerifyServer($holder, (string) getenv('DB_SOCKET'));
    $lock = $holder->selectOne("SELECT GET_LOCK('catalog-identity-activation', 0) AS acquired");
    if ($lock === null || (int) $lock->acquired !== 1) {
        throw new RuntimeException('CAT-01 activation mutex fixture could not acquire the lock.');
    }
    try {
        $before = cat01ActivationSnapshot($db);
        $migrationStarted = false;
        $app['events']->listen(MigrationsStarted::class, function () use (&$migrationStarted): void {
            $migrationStarted = true;
        });
        $kernel = $app->make(Kernel::class);
        expect($kernel->call('catalog:activate-identity', ['--read-connection' => 'catalog_preflight']))->not->toBe(0)
            ->and($migrationStarted)->toBeFalse()
            ->and(cat01ActivationSnapshot($db))->toEqual($before);
    } finally {
        $holder->selectOne("SELECT RELEASE_LOCK('catalog-identity-activation') AS released");
    }
});

test('activation blocks case equivalent legacy barcodes without disclosure or writes', function () {
    cat01ActivationRequireOptIn();
    [$app, $db] = cat01ActivationBoot();
    $product = cat01ActivationFixture($app, function (Connection $db): Product {
        [$product] = cat01ActivationLiveProduct($db);
        $first = ProductVariant::factory()->for($product)->create([
            'identifier' => 'CAT01-COLLISION-ONE', 'barcode' => 'CAT01-SECRET-BARCODE', 'status' => 'archived',
        ]);
        $second = ProductVariant::factory()->for($product)->create([
            'identifier' => 'CAT01-COLLISION-TWO', 'barcode' => 'CAT01-DISTINCT-BARCODE', 'status' => 'active',
        ]);
        $db->table('product_variants')->where('id', $second->id)->update(['barcode' => 'cat01-secret-barcode', 'barcode_key' => null]);
        $db->table('product_variants')->where('id', $first->id)->update(['barcode_key' => null]);

        return $product;
    });
    $before = cat01ActivationSnapshot($db);
    $started = false;
    $app['events']->listen(MigrationsStarted::class, function () use (&$started): void {
        $started = true;
    });
    $kernel = $app->make(Kernel::class);
    $exit = $kernel->call('catalog:activate-identity', ['--read-connection' => 'catalog_preflight']);

    expect($exit)->not->toBe(0)
        ->and($started)->toBeFalse()
        ->and($kernel->output())->not->toContain('CAT01-SECRET-BARCODE')
        ->not->toContain('cat01-secret-barcode')
        ->not->toContain($product->name)
        ->and(cat01ActivationSnapshot($db))->toEqual($before);
});

test('activation rejects incompatible legacy index metadata before migration', function () {
    cat01ActivationRequireOptIn();
    [$app, $db] = cat01ActivationBoot();
    cat01ActivationFixture($app, function (Connection $fixture): void {
        cat01ActivationLiveProduct($fixture);
        $fixture->statement('ALTER TABLE product_variants DROP INDEX product_variants_identifier_unique');
    });
    $before = cat01ActivationSnapshot($db);
    $started = false;
    $app['events']->listen(MigrationsStarted::class, function () use (&$started): void {
        $started = true;
    });
    $kernel = $app->make(Kernel::class);
    expect($kernel->call('catalog:activate-identity', ['--read-connection' => 'catalog_preflight']))->not->toBe(0)
        ->and($started)->toBeFalse()
        ->and(cat01ActivationSnapshot($db))->toEqual($before);
});

test('activation rejects an unavailable or wrong target preflight connection', function (string $case) {
    cat01ActivationRequireOptIn();
    [$app, $db] = cat01ActivationBoot();
    cat01ActivationFixture($app, fn (Connection $fixture) => cat01ActivationLiveProduct($fixture));
    if ($case === 'wrong target') {
        $readerConfig = $app['config']->get('database.connections.catalog_preflight');
        $readerConfig['database'] = 'information_schema';
        $app['config']->set('database.connections.catalog_wrong_target', $readerConfig);
    }
    $before = cat01ActivationSnapshot($db);
    $started = false;
    $app['events']->listen(MigrationsStarted::class, function () use (&$started): void {
        $started = true;
    });
    $kernel = $app->make(Kernel::class);
    $connection = $case === 'wrong target' ? 'catalog_wrong_target' : 'catalog_missing_reader';
    expect($kernel->call('catalog:activate-identity', ['--read-connection' => $connection]))->not->toBe(0)
        ->and($started)->toBeFalse()
        ->and(cat01ActivationSnapshot($db))->toEqual($before);
})->with(['missing reader' => 'missing reader', 'wrong target' => 'wrong target']);

test('activation rejects a select only default writer without writes', function () {
    cat01ActivationRequireOptIn();
    [$app, $db] = cat01ActivationBoot();
    cat01ActivationFixture($app, fn (Connection $fixture) => cat01ActivationLiveProduct($fixture));
    $before = cat01ActivationSnapshot($db);
    $started = false;
    $app['events']->listen(MigrationsStarted::class, function () use (&$started): void {
        $started = true;
    });
    $app['config']->set('database.default', 'catalog_preflight');
    try {
        $kernel = $app->make(Kernel::class);
        expect($kernel->call('catalog:activate-identity', ['--read-connection' => 'catalog_preflight']))->not->toBe(0)
            ->and($started)->toBeFalse()
            ->and(cat01ActivationSnapshot($db))->toEqual($before);
    } finally {
        $app['config']->set('database.default', 'mysql');
    }
});

test('activation fails closed when its mutex is lost after migration', function () {
    cat01ActivationRequireOptIn();
    [$app, $db] = cat01ActivationBoot();
    cat01ActivationFixture($app, fn (Connection $fixture) => cat01ActivationLiveProduct($fixture));
    $witnessed = false;
    $heldBeforeRelease = false;
    $released = false;
    $app['events']->listen(MigrationsEnded::class, function () use ($db, &$witnessed, &$heldBeforeRelease, &$released): void {
        $witnessed = true;
        $owner = $db->selectOne("SELECT IS_USED_LOCK('catalog-identity-activation') AS owner, CONNECTION_ID() AS current_id");
        $heldBeforeRelease = $owner !== null && $owner->owner !== null && (int) $owner->owner === (int) $owner->current_id;
        $result = $db->selectOne("SELECT RELEASE_LOCK('catalog-identity-activation') AS released");
        $released = $result !== null && (int) $result->released === 1;
    });
    $kernel = $app->make(Kernel::class);
    $exit = $kernel->call('catalog:activate-identity', ['--read-connection' => 'catalog_preflight']);

    expect($witnessed)->toBeTrue()
        ->and($heldBeforeRelease)->toBeTrue()
        ->and($released)->toBeTrue()
        ->and($exit)->not->toBe(0);
});
