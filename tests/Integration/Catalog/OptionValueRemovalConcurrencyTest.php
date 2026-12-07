<?php

declare(strict_types=1);

use App\Enums\PermissionsEnum;
use App\Models\Brand;
use App\Models\MeasurementUnit;
use App\Models\Product;
use App\Models\ProductOption;
use App\Models\ProductOptionValue;
use App\Models\ProductVariant;
use App\Models\User;
use Illuminate\Contracts\Http\Kernel;
use Illuminate\Database\Connection;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Bootstrap\HandleExceptions;
use Illuminate\Http\Request;
use PHPUnit\Framework\Assert;
use Spatie\Permission\Models\Permission;
use Symfony\Component\Process\Process;

function optionRemovalLaravelHandler(mixed $handler, string $method): bool
{
    if (! $handler instanceof Closure) {
        return false;
    }
    $reflection = new ReflectionFunction($handler);

    return $reflection->getClosureThis() instanceof HandleExceptions
        && ($reflection->getStaticVariables()['method'] ?? null) === $method;
}

function optionRemovalConnectionId(Connection $connection, string $socket): int
{
    $server = $connection->selectOne('SELECT CONNECTION_ID() AS id, @@skip_networking AS offline, @@datadir AS directory, DATABASE() AS schema_name, @@transaction_isolation AS isolation_level');
    if ($server === null || (int) $server->offline !== 1
        || $server->directory !== dirname($socket) . '/data/'
        || $server->schema_name !== 'cat01_disposable'
        || $server->isolation_level !== 'REPEATABLE-READ') {
        throw new RuntimeException('Option removal safety guard rejected the MySQL server.');
    }

    return (int) $server->id;
}

/** @return array{Application, int} */
function optionRemovalBoot(bool $restoreHandlers = false): array
{
    $root = getcwd();
    $socket = getenv('DB_SOCKET');
    if ($root === false || getenv('OPTION_VALUE_MYSQL_CONCURRENCY') !== '1'
        || getenv('APP_ENV') !== 'testing' || getenv('DB_CONNECTION') !== 'mysql'
        || getenv('DB_DATABASE') !== 'cat01_disposable'
        || getenv('SESSION_DRIVER') !== 'array' || getenv('CACHE_DRIVER') !== 'array'
        || getenv('QUEUE_CONNECTION') !== 'sync'
        || getenv('DATABASE_URL') !== false || getenv('DB_URL') !== false
        || getenv('APP_CONFIG_CACHE') !== false || getenv('APP_BASE_PATH') !== false
        || getenv('APP_ENV_FILE') !== false
        || ! is_string($socket)
        || ! preg_match('~^/var/tmp/opencode-option-value-mysql\.[A-Za-z0-9]+/mysql\.sock$~D', $socket)
        || ! is_dir(dirname($socket)) || is_link(dirname($socket))
        || realpath(dirname($socket)) !== dirname($socket)
        || ! function_exists('posix_geteuid')
        || fileowner(dirname($socket)) !== posix_geteuid()
        || (fileperms(dirname($socket)) & 0077) !== 0
        || ! file_exists($socket) || filetype($socket) !== 'socket' || is_link($socket)
        || file_exists($root . '/.env') || file_exists($root . '/.env.testing')
        || file_exists($root . '/bootstrap/cache/config.php')) {
        throw new RuntimeException('Option removal safety guard rejected the process environment.');
    }

    require_once $root . '/vendor/autoload.php';
    $app = require $root . '/bootstrap/app.php';
    $storage = dirname($socket) . '/storage';
    if (is_link($storage) || (file_exists($storage) && (! is_dir($storage)
        || realpath($storage) !== $storage || fileowner($storage) !== posix_geteuid()
        || (fileperms($storage) & 0077) !== 0))) {
        throw new RuntimeException('Option removal safety guard rejected storage.');
    }
    $app->useStoragePath($storage);
    $previousError = null;
    $previousException = null;
    if ($restoreHandlers) {
        $previousError = set_error_handler(static fn (): bool => false);
        restore_error_handler();
        $previousException = set_exception_handler(static function (Throwable $exception): void {});
        restore_exception_handler();
    }
    try {
        $app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
    } finally {
        if ($restoreHandlers) {
            $currentError = set_error_handler(static fn (): bool => false);
            restore_error_handler();
            if ($currentError !== $previousError && optionRemovalLaravelHandler($currentError, 'handleError')) {
                restore_error_handler();
            }
            $currentException = set_exception_handler(static function (Throwable $exception): void {});
            restore_exception_handler();
            if ($currentException !== $previousException && optionRemovalLaravelHandler($currentException, 'handleException')) {
                restore_exception_handler();
            }
        }
    }

    $config = $app['config'];
    if (realpath($app->basePath()) !== $root || ! $app->environment('testing')
        || $app->configurationIsCached() || $app->storagePath() !== $storage
        || $config->get('database.default') !== 'mysql'
        || $config->get('database.connections.mysql.driver') !== 'mysql'
        || $config->get('database.connections.mysql.unix_socket') !== $socket
        || $config->get('database.connections.mysql.database') !== 'cat01_disposable'
        || $config->get('database.connections.mysql.url') !== null
        || $config->get('session.driver') !== 'array' || $config->get('cache.default') !== 'array'
        || $config->get('queue.default') !== 'sync') {
        throw new RuntimeException('Option removal safety guard rejected effective Laravel configuration.');
    }

    $connectionId = optionRemovalConnectionId($app['db']->connection('mysql'), $socket);
    if (! is_dir($storage) && ! mkdir($storage, 0700) && ! is_dir($storage)) {
        throw new RuntimeException('Could not create isolated storage.');
    }

    return [$app, $connectionId];
}

if (in_array($argv[1] ?? null, ['--option-removal-attach-worker', '--option-removal-delete-worker'], true)) {
    try {
        $deleting = $argv[1] === '--option-removal-delete-worker';
        if (count($argv) !== ($deleting ? 7 : 6) || ! ctype_digit($argv[3]) || ! ctype_digit($argv[4])
            || ! ctype_digit($argv[5]) || ($deleting && ! ctype_digit($argv[6]))) {
            throw new RuntimeException('Invalid option removal worker arguments.');
        }
        [$app, $connectionId] = optionRemovalBoot();
        [$directory, $userId, $productId, $valueId] = array_slice($argv, 2, 4);
        $parent = dirname((string) getenv('DB_SOCKET'));
        if (! preg_match('~^' . preg_quote($parent, '~') . '/option-barrier-[a-f0-9]{24}$~D', $directory)
            || ! is_dir($directory) || is_link($directory) || realpath($directory) !== $directory
            || fileowner($directory) !== posix_geteuid() || (fileperms($directory) & 0077) !== 0) {
            throw new RuntimeException('Invalid private attachment barrier.');
        }
        if (file_put_contents($directory . '/connection', (string) $connectionId, LOCK_EX) === false) {
            throw new RuntimeException('Could not publish worker connection.');
        }
        $app['auth']->guard('web')->onceUsingId((int) $userId);
        $edit = $app['url']->route('products.edit', ['product' => $productId]);
        $url = $deleting
            ? $app['url']->route('value.destroy', ['product' => $productId, 'option' => $argv[6], 'value' => $valueId])
            : $app['url']->route('variant.store', ['product' => $productId]);
        $request = Request::create($url, $deleting ? 'DELETE' : 'POST', $deleting
            ? ['require_remaining_value' => true]
            : ['option_value_ids' => [(int) $valueId]], [], [], ['HTTP_REFERER' => $edit]);
        $kernel = $app->make(Kernel::class);
        $response = $kernel->handle($request);
        $errors = $request->session()->get('errors');
        echo json_encode([
            'connection_id' => $connectionId,
            'status' => $response->getStatusCode(),
            'location' => $response->headers->get('Location'),
            'errors' => $errors ? $errors->getBag('default')->all() : [],
            'removal_errors' => $errors ? $errors->getBag('default')->get('optionValueRemoval') : [],
        ], JSON_THROW_ON_ERROR);
        $kernel->terminate($request, $response);
    } catch (Throwable $e) {
        fwrite(STDERR, get_class($e) . ': ' . $e->getMessage() . "\n");
        exit(1);
    }
    exit(0);
}

test('a committed removal wins against a waiting manual attachment without a partial variant', function () {
    if (getenv('OPTION_VALUE_MYSQL_CONCURRENCY') !== '1') {
        Assert::markTestSkipped('Explicit disposable option-value MySQL opt-in required.');
    }

    [$app, $holderId] = optionRemovalBoot(true);
    $socket = (string) getenv('DB_SOCKET');
    $directory = dirname($socket) . '/option-barrier-' . bin2hex(random_bytes(12));
    if (! mkdir($directory, 0700)) {
        throw new RuntimeException('Could not create private attachment barrier.');
    }
    $holder = $app['db']->connection('mysql');
    $process = null;
    $product = null;
    $user = null;
    $brand = null;
    $unit = null;
    try {
        Permission::findOrCreate(PermissionsEnum::PRODUCTS_EDIT->value, 'web');
        Permission::findOrCreate(PermissionsEnum::PRODUCTS_DELETE->value, 'web');
        $user = User::factory()->create();
        $user->givePermissionTo(PermissionsEnum::PRODUCTS_EDIT, PermissionsEnum::PRODUCTS_DELETE);
        $brand = Brand::factory()->create();
        $unit = MeasurementUnit::factory()->create();
        $product = Product::factory()->create(['brand_id' => $brand->id, 'measurement_unit_id' => $unit->id]);
        $option = ProductOption::factory()->create(['product_id' => $product->id, 'name' => 'Presentación']);
        $day = ProductOptionValue::factory()->create(['product_option_id' => $option->id, 'value' => 'Día']);
        $night = ProductOptionValue::factory()->create(['product_option_id' => $option->id, 'value' => 'Noche']);
        $variant = ProductVariant::factory()->for($product)->create();
        $variant->values()->attach($night);
        $tables = ['products', 'product_options', 'product_option_values', 'product_variants', 'product_variant_option_values'];
        $before = [];
        foreach ($tables as $table) {
            $query = $holder->table($table);
            $table === 'product_variant_option_values'
                ? $query->orderBy('product_variant_id')->orderBy('product_option_value_id')
                : $query->orderBy('id');
            $before[$table] = $query->get()->map(fn ($row) => (array) $row)->all();
        }

        $app['config']->set('database.connections.option_observer', $app['config']->get('database.connections.mysql'));
        $app['config']->set('database.connections.option_fresh', $app['config']->get('database.connections.mysql'));
        $observer = $app['db']->connection('option_observer');
        $observerId = optionRemovalConnectionId($observer, $socket);
        $holder->beginTransaction();
        $holder->table('products')->where('id', $product->id)->lockForUpdate()->first();
        $process = new Process([
            PHP_BINARY, __FILE__, '--option-removal-attach-worker', $directory, (string) $user->id,
            (string) $product->id, (string) $day->id,
        ], $app->basePath(), null, null, 45);
        $process->start();
        $deadline = microtime(true) + 20;
        $workerId = null;
        $lock = null;
        while ($lock === null) {
            if (! $process->isRunning()) {
                throw new RuntimeException('Attachment worker exited before product lock: ' . $process->getErrorOutput() . $process->getOutput());
            }
            clearstatcache();
            if ($workerId === null && is_file($directory . '/connection')) {
                $marker = file_get_contents($directory . '/connection');
                if ($marker === false || ! ctype_digit($marker)) {
                    throw new RuntimeException('Invalid attachment connection marker.');
                }
                $workerId = (int) $marker;
                if ($workerId === $holderId || $workerId === $observerId || $holderId === $observerId) {
                    throw new RuntimeException('Attachment, holder and observer connections must be independent.');
                }
            }
            if ($workerId !== null) {
                $lock = $observer->selectOne(
                    'SELECT l.INDEX_NAME AS index_name FROM performance_schema.data_lock_waits w JOIN performance_schema.data_locks l ON l.ENGINE_LOCK_ID=w.REQUESTING_ENGINE_LOCK_ID JOIN performance_schema.threads x ON x.THREAD_ID=w.REQUESTING_THREAD_ID JOIN information_schema.innodb_trx y ON y.trx_id=w.BLOCKING_ENGINE_TRANSACTION_ID WHERE x.PROCESSLIST_ID=? AND y.trx_mysql_thread_id=? AND l.OBJECT_SCHEMA=DATABASE() AND l.OBJECT_NAME=? AND l.INDEX_NAME=?',
                    [$workerId, $holderId, 'products', 'PRIMARY'],
                );
            }
            if ($lock === null && microtime(true) >= $deadline) {
                throw new RuntimeException('Attachment did not reach the product row wait after request validation.');
            }
            if ($lock === null) {
                usleep(10000);
            }
        }

        $app['auth']->guard('web')->onceUsingId($user->id);
        $edit = $app['url']->route('products.edit', $product);
        $request = Request::create($app['url']->route('value.destroy', [
            'product' => $product, 'option' => $option, 'value' => $day,
        ]), 'DELETE', ['require_remaining_value' => true], [], [], ['HTTP_REFERER' => $edit]);
        $kernel = $app->make(Kernel::class);
        $response = $kernel->handle($request);
        $errors = $request->session()->get('errors');
        if ($response->getStatusCode() !== 302 || $response->headers->get('Location') !== $edit
            || ($errors && $errors->getBag('default')->any())) {
            throw new RuntimeException('Removal did not succeed at the observed lock barrier: HTTP ' . $response->getStatusCode());
        }
        $holder->commit();
        $kernel->terminate($request, $response);
        $process->wait();
        if (! $process->isSuccessful()) {
            throw new RuntimeException('Attachment worker failed after removal commit: ' . $process->getErrorOutput() . $process->getOutput());
        }
        $result = json_decode($process->getOutput(), true, 512, JSON_THROW_ON_ERROR);
        $fresh = $app['db']->connection('option_fresh');
        $freshId = optionRemovalConnectionId($fresh, $socket);
        $after = [];
        foreach ($tables as $table) {
            $query = $fresh->table($table);
            $table === 'product_variant_option_values'
                ? $query->orderBy('product_variant_id')->orderBy('product_option_value_id')
                : $query->orderBy('id');
            $after[$table] = $query->get()->map(fn ($row) => (array) $row)->all();
        }
        expect($freshId)->not->toBe($holderId)->not->toBe($observerId)->not->toBe($workerId)
            ->and($result['connection_id'])->toBe($workerId)
            ->and($after['product_option_values'])->toBe(array_values(array_filter(
                $before['product_option_values'], fn ($row) => (int) $row['id'] !== $day->id,
            )));
        foreach (['products', 'product_options', 'product_variants', 'product_variant_option_values'] as $table) {
            expect($after[$table])->toBe($before[$table]);
        }
        expect($result['status'])->toBe(302)
            ->and($result['location'])->toBe($edit)
            ->and($result['errors'])->not->toBeEmpty();
    } finally {
        if ($process !== null && $process->isRunning()) {
            $process->stop(1);
        }
        if ($holder->transactionLevel() > 0) {
            $holder->rollBack();
        }
        if ($product !== null) {
            $holder->table('products')->where('id', $product->id)->delete();
        }
        if ($user !== null) {
            $holder->table('model_has_permissions')->where('model_type', User::class)->where('model_id', $user->id)->delete();
            $holder->table('users')->where('id', $user->id)->delete();
        }
        if ($brand !== null) {
            $holder->table('brands')->where('id', $brand->id)->delete();
        }
        if ($unit !== null) {
            $holder->table('measurement_units')->where('id', $unit->id)->delete();
        }
        foreach (glob($directory . '/*') ?: [] as $file) {
            unlink($file);
        }
        rmdir($directory);
    }
});

/** @return array<string, array<mixed>> */
function optionRemovalCommittedSnapshot(Connection $connection): array
{
    $snapshot = [];
    foreach (['products', 'product_options', 'product_option_values', 'product_variants', 'product_variant_option_values'] as $table) {
        $query = $connection->table($table);
        $table === 'product_variant_option_values'
            ? $query->orderBy('product_variant_id')->orderBy('product_option_value_id')
            : $query->orderBy('id');
        $snapshot[$table] = $query->get()->map(fn ($row) => (array) $row)->all();
    }

    return $snapshot;
}

test('a waiting Edit removal preserves the winner and rejects a stale target', function (string $winner) {
    if (getenv('OPTION_VALUE_MYSQL_CONCURRENCY') !== '1') {
        Assert::markTestSkipped('Explicit disposable option-value MySQL opt-in required.');
    }

    [$app, $holderId] = optionRemovalBoot(true);
    $socket = (string) getenv('DB_SOCKET');
    $directory = dirname($socket) . '/option-barrier-' . bin2hex(random_bytes(12));
    if (! mkdir($directory, 0700)) {
        throw new RuntimeException('Could not create private removal barrier.');
    }
    $holder = $app['db']->connection('mysql');
    $process = null;
    $product = null;
    $user = null;
    $brand = null;
    $unit = null;
    try {
        Permission::findOrCreate(PermissionsEnum::PRODUCTS_EDIT->value, 'web');
        Permission::findOrCreate(PermissionsEnum::PRODUCTS_DELETE->value, 'web');
        $user = User::factory()->create();
        $user->givePermissionTo(PermissionsEnum::PRODUCTS_EDIT, PermissionsEnum::PRODUCTS_DELETE);
        $brand = Brand::factory()->create();
        $unit = MeasurementUnit::factory()->create();
        $product = Product::factory()->create(['brand_id' => $brand->id, 'measurement_unit_id' => $unit->id]);
        $option = ProductOption::factory()->create(['product_id' => $product->id, 'name' => 'Presentación']);
        $day = ProductOptionValue::factory()->create(['product_option_id' => $option->id, 'value' => 'Día']);
        $night = ProductOptionValue::factory()->create(['product_option_id' => $option->id, 'value' => 'Noche']);
        $before = optionRemovalCommittedSnapshot($holder);
        $app['config']->set('database.connections.option_observer', $app['config']->get('database.connections.mysql'));
        $app['config']->set('database.connections.option_fresh', $app['config']->get('database.connections.mysql'));
        $observer = $app['db']->connection('option_observer');
        $observerId = optionRemovalConnectionId($observer, $socket);
        if ($holderId === $observerId) {
            throw new RuntimeException('Holder and observer connections must be independent.');
        }

        $holder->beginTransaction();
        $holder->table('products')->where('id', $product->id)->lockForUpdate()->first();
        $app['auth']->guard('web')->onceUsingId($user->id);
        $edit = $app['url']->route('products.edit', $product);
        $url = $winner === 'attachment'
            ? $app['url']->route('variant.store', ['product' => $product])
            : $app['url']->route('value.destroy', ['product' => $product, 'option' => $option, 'value' => $night]);
        $request = Request::create($url, $winner === 'attachment' ? 'POST' : 'DELETE', $winner === 'attachment'
            ? ['option_value_ids' => [$day->id]]
            : ['require_remaining_value' => true], [], [], ['HTTP_REFERER' => $edit]);
        $kernel = $app->make(Kernel::class);
        $response = $kernel->handle($request);
        $errors = $request->session()->get('errors');
        if ($response->getStatusCode() !== 302 || $response->headers->get('Location') !== $edit
            || ($errors && $errors->getBag('default')->any())) {
            throw new RuntimeException('Winning Web request failed before the wait: HTTP ' . $response->getStatusCode());
        }
        $winningState = optionRemovalCommittedSnapshot($holder);
        if ($winner === 'attachment') {
            $created = $holder->table('product_variants')->where('product_id', $product->id)->sole();
            expect($holder->table('product_variant_option_values')->where('product_variant_id', $created->id)
                ->where('product_option_value_id', $day->id)->count())->toBe(1)
                ->and($winningState['product_option_values'])->toBe($before['product_option_values'])
                ->and($winningState['products'])->toBe($before['products'])
                ->and($winningState['product_options'])->toBe($before['product_options']);
        } else {
            expect($winningState['product_option_values'])->toBe(array_values(array_filter(
                $before['product_option_values'], fn ($row) => (int) $row['id'] !== $night->id,
            )));
            foreach (['products', 'product_options', 'product_variants', 'product_variant_option_values'] as $table) {
                expect($winningState[$table])->toBe($before[$table]);
            }
        }

        $process = new Process([
            PHP_BINARY, __FILE__, '--option-removal-delete-worker', $directory, (string) $user->id,
            (string) $product->id, (string) $day->id, (string) $option->id,
        ], $app->basePath(), null, null, 45);
        $process->start();
        $deadline = microtime(true) + 20;
        $workerId = null;
        $lock = null;
        while (true) {
            clearstatcache();
            if ($workerId === null && is_file($directory . '/connection')) {
                $marker = file_get_contents($directory . '/connection');
                if ($marker === false || ! ctype_digit($marker)) {
                    throw new RuntimeException('Invalid removal worker connection marker.');
                }
                $workerId = (int) $marker;
                if ($workerId === $holderId || $workerId === $observerId) {
                    throw new RuntimeException('Removal worker connection is not independent.');
                }
            }
            if ($workerId !== null) {
                $lock = $observer->selectOne(
                    'SELECT l.INDEX_NAME AS index_name FROM performance_schema.data_lock_waits w JOIN performance_schema.data_locks l ON l.ENGINE_LOCK_ID=w.REQUESTING_ENGINE_LOCK_ID JOIN performance_schema.threads x ON x.THREAD_ID=w.REQUESTING_THREAD_ID JOIN information_schema.innodb_trx y ON y.trx_id=w.BLOCKING_ENGINE_TRANSACTION_ID WHERE x.PROCESSLIST_ID=? AND y.trx_mysql_thread_id=? AND l.OBJECT_SCHEMA=DATABASE() AND l.OBJECT_NAME=? AND l.INDEX_NAME=?',
                    [$workerId, $holderId, 'products', 'PRIMARY'],
                );
            }
            if ($lock !== null) {
                break;
            }
            if (! $process->isRunning()) {
                if ($workerId === null || ! $process->isSuccessful()) {
                    throw new RuntimeException('Removal worker setup failed before an observable wait: ' . $process->getErrorOutput() . $process->getOutput());
                }
                Assert::fail('Product red: authenticated removal completed without waiting on the locked product row; worker response: ' . $process->getOutput());
            }
            if (microtime(true) >= $deadline) {
                if ($workerId === null) {
                    throw new RuntimeException('Removal worker did not publish its guarded connection.');
                }
                Assert::fail('Product red: removal did not reach the shared product row lock while the winning request held it.');
            }
            usleep(10000);
        }

        $holder->commit();
        $kernel->terminate($request, $response);
        $process->wait();
        if (! $process->isSuccessful()) {
            throw new RuntimeException('Removal worker failed after winner commit: ' . $process->getErrorOutput() . $process->getOutput());
        }
        $result = json_decode($process->getOutput(), true, 512, JSON_THROW_ON_ERROR);
        $fresh = $app['db']->connection('option_fresh');
        $freshId = optionRemovalConnectionId($fresh, $socket);
        expect($freshId)->not->toBe($holderId)->not->toBe($observerId)->not->toBe($workerId)
            ->and($result['connection_id'])->toBe($workerId)
            ->and(optionRemovalCommittedSnapshot($fresh))->toBe($winningState)
            ->and($result['status'])->toBe(302)
            ->and($result['location'])->toBe($edit)
            ->and($result['removal_errors'])->not->toBeEmpty();
    } finally {
        if ($process !== null && $process->isRunning()) {
            $process->stop(1);
        }
        if ($holder->transactionLevel() > 0) {
            $holder->rollBack();
        }
        if ($product !== null) {
            $holder->table('products')->where('id', $product->id)->delete();
        }
        if ($user !== null) {
            $holder->table('model_has_permissions')->where('model_type', User::class)->where('model_id', $user->id)->delete();
            $holder->table('users')->where('id', $user->id)->delete();
        }
        if ($brand !== null) {
            $holder->table('brands')->where('id', $brand->id)->delete();
        }
        if ($unit !== null) {
            $holder->table('measurement_units')->where('id', $unit->id)->delete();
        }
        foreach (glob($directory . '/*') ?: [] as $file) {
            unlink($file);
        }
        rmdir($directory);
    }
})->with([
    'attachment wins before removal' => ['attachment'],
    'one removal wins before another' => ['removal'],
]);
