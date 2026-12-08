<?php

declare(strict_types=1);

use App\Enums\PermissionsEnum;
use App\Models\Brand;
use App\Models\Category;
use App\Models\MeasurementUnit;
use App\Models\Product;
use App\Models\ProductOption;
use App\Models\ProductOptionValue;
use App\Models\User;
use Illuminate\Contracts\Http\Kernel;
use Illuminate\Database\Connection;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Bootstrap\HandleExceptions;
use Illuminate\Http\Request;
use PHPUnit\Framework\Assert;
use Spatie\Permission\Models\Permission;
use Symfony\Component\Process\Process;

function stageConcurrencyConnectionId(Connection $connection, string $socket): int
{
    $row = $connection->selectOne('SELECT CONNECTION_ID() AS id, @@version AS version, @@skip_networking AS offline, @@datadir AS directory, DATABASE() AS schema_name, @@transaction_isolation AS isolation_level');
    if ($row === null || (int) $row->offline !== 1 || $row->directory !== dirname($socket) . '/data/'
        || $row->schema_name !== 'cat01_disposable' || $row->isolation_level !== 'REPEATABLE-READ'
        || ! str_starts_with((string) $row->version, '8.4.')) {
        throw new RuntimeException('SETUP: server identity or isolation rejected.');
    }

    return (int) $row->id;
}

function stageConcurrencyLaravelHandler(mixed $handler, string $method): bool
{
    if (! $handler instanceof Closure) {
        return false;
    }
    $reflection = new ReflectionFunction($handler);

    return $reflection->getClosureThis() instanceof HandleExceptions
        && ($reflection->getStaticVariables()['method'] ?? null) === $method;
}

/** @return array{Application, int} */
function stageConcurrencyBoot(bool $restoreHandlers = false): array
{
    $root = getcwd();
    $socket = getenv('DB_SOCKET');
    if ($root === false || getenv('STAGE_VARIANTS_MYSQL_CONCURRENCY') !== '1'
        || getenv('APP_ENV') !== 'testing' || getenv('DB_CONNECTION') !== 'mysql'
        || getenv('DB_DATABASE') !== 'cat01_disposable'
        || getenv('SESSION_DRIVER') !== 'array' || getenv('CACHE_DRIVER') !== 'array'
        || getenv('QUEUE_CONNECTION') !== 'sync'
        || getenv('DATABASE_URL') !== false || getenv('DB_URL') !== false
        || getenv('APP_CONFIG_CACHE') !== false || getenv('APP_BASE_PATH') !== false
        || getenv('APP_ENV_FILE') !== false || ! is_string($socket)
        || ! preg_match('~^/var/tmp/opencode-stage-variant-mysql\.[A-Za-z0-9]+/mysql\.sock$~D', $socket)
        || ! is_dir(dirname($socket)) || is_link(dirname($socket))
        || realpath(dirname($socket)) !== dirname($socket)
        || ! function_exists('posix_geteuid') || fileowner(dirname($socket)) !== posix_geteuid()
        || (fileperms(dirname($socket)) & 0077) !== 0
        || ! file_exists($socket) || filetype($socket) !== 'socket' || is_link($socket)
        || file_exists($root . '/.env') || file_exists($root . '/.env.testing')
        || file_exists($root . '/bootstrap/cache/config.php')) {
        throw new RuntimeException('SETUP: process environment rejected.');
    }

    require_once $root . '/vendor/autoload.php';
    $app = require $root . '/bootstrap/app.php';
    $storage = dirname($socket) . '/storage';
    if (is_link($storage) || (file_exists($storage) && (! is_dir($storage)
        || realpath($storage) !== $storage || fileowner($storage) !== posix_geteuid()
        || (fileperms($storage) & 0077) !== 0))) {
        throw new RuntimeException('SETUP: storage rejected.');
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
            if ($currentError !== $previousError && stageConcurrencyLaravelHandler($currentError, 'handleError')) {
                restore_error_handler();
            }
            $currentException = set_exception_handler(static function (Throwable $exception): void {});
            restore_exception_handler();
            if ($currentException !== $previousException && stageConcurrencyLaravelHandler($currentException, 'handleException')) {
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
        throw new RuntimeException('SETUP: effective configuration rejected.');
    }
    $id = stageConcurrencyConnectionId($app['db']->connection('mysql'), $socket);
    if (! is_dir($storage) && ! mkdir($storage, 0700) && ! is_dir($storage)) {
        throw new RuntimeException('SETUP: isolated storage creation failed.');
    }

    return [$app, $id];
}

if (($argv[1] ?? null) === '--stage-variants-matrix-worker') {
    try {
        if (count($argv) !== 11 || ! in_array($argv[10], ['save', 'manual', 'option'], true)) {
            throw new RuntimeException('SETUP: invalid matrix worker arguments.');
        }
        foreach (array_slice($argv, 3, 7) as $argument) {
            if (! ctype_digit($argument)) {
                throw new RuntimeException('SETUP: invalid matrix worker identifier.');
            }
        }
        [$app, $connectionId] = stageConcurrencyBoot();
        [$directory, $userId, $productId, $red, $blue, $small, $medium, $optionId, $mode] = array_slice($argv, 2);
        $parent = dirname((string) getenv('DB_SOCKET'));
        if (! preg_match('~^' . preg_quote($parent, '~') . '/stage-barrier-[a-f0-9]{24}$~D', $directory)
            || ! is_dir($directory) || is_link($directory) || realpath($directory) !== $directory
            || fileowner($directory) !== posix_geteuid() || (fileperms($directory) & 0077) !== 0) {
            throw new RuntimeException('SETUP: invalid matrix barrier.');
        }
        if (file_put_contents($directory . '/connection', (string) $connectionId, LOCK_EX) === false) {
            throw new RuntimeException('SETUP: cannot publish matrix connection.');
        }
        $app['auth']->guard('web')->onceUsingId((int) $userId);
        $edit = $app['url']->route('products.edit', ['product' => $productId]);
        if ($mode === 'save') {
            $url = $app['url']->route('products.update', ['product' => $productId]);
            $method = 'PUT';
            $data = ['description' => 'Must not persist', 'pending_variants' => [
                ['option_value_ids' => [(int) $red, (int) $small]],
            ]];
        } elseif ($mode === 'manual') {
            $url = $app['url']->route('variant.store', ['product' => $productId]);
            $method = 'POST';
            $data = ['option_value_ids' => [(int) $red, (int) $small]];
        } else {
            $url = $app['url']->route('option.destroy', ['product' => $productId, 'option' => $optionId]);
            $method = 'DELETE';
            $data = [];
        }
        $request = Request::create($url, $method, $data, [], [], ['HTTP_REFERER' => $edit]);
        $kernel = $app->make(Kernel::class);
        $response = $kernel->handle($request);
        $errors = $request->session()->get('errors');
        $bag = $errors ? $errors->getBag('default') : null;
        echo json_encode([
            'connection_id' => $connectionId,
            'status' => $response->getStatusCode(),
            'location' => $response->headers->get('Location'),
            'all_errors' => $bag ? $bag->all() : [],
            'row_errors' => $bag ? $bag->get('pending_variants.0.option_value_ids') : [],
            'option_errors' => $bag ? $bag->get('optionRemoval') : [],
        ], JSON_THROW_ON_ERROR);
        $kernel->terminate($request, $response);
    } catch (Throwable $exception) {
        fwrite(STDERR, 'WORKER: ' . get_class($exception) . ': ' . $exception->getMessage() . "\n");
        exit(1);
    }
    exit(0);
}

if (($argv[1] ?? null) === '--stage-variants-save-worker') {
    try {
        if (count($argv) !== 9) {
            throw new RuntimeException('SETUP: invalid worker arguments.');
        }
        foreach (array_slice($argv, 3) as $argument) {
            if (! ctype_digit($argument)) {
                throw new RuntimeException('SETUP: invalid worker identifier.');
            }
        }
        [$app, $connectionId] = stageConcurrencyBoot();
        [$directory, $userId, $productId, $red, $blue, $small, $medium] = array_slice($argv, 2);
        $parent = dirname((string) getenv('DB_SOCKET'));
        if (! preg_match('~^' . preg_quote($parent, '~') . '/stage-barrier-[a-f0-9]{24}$~D', $directory)
            || ! is_dir($directory) || is_link($directory) || realpath($directory) !== $directory
            || fileowner($directory) !== posix_geteuid() || (fileperms($directory) & 0077) !== 0) {
            throw new RuntimeException('SETUP: invalid worker barrier.');
        }
        if (file_put_contents($directory . '/connection', (string) $connectionId, LOCK_EX) === false) {
            throw new RuntimeException('SETUP: cannot publish worker connection.');
        }
        $app['auth']->guard('web')->onceUsingId((int) $userId);
        $edit = $app['url']->route('products.edit', ['product' => $productId]);
        $request = Request::create($app['url']->route('products.update', ['product' => $productId]), 'PUT', [
            'description' => 'Must not persist',
            'pending_variants' => [
                ['option_value_ids' => [(int) $red, (int) $medium]],
                ['option_value_ids' => [(int) $blue, (int) $small]],
            ],
        ], [], [], ['HTTP_REFERER' => $edit]);
        $kernel = $app->make(Kernel::class);
        $response = $kernel->handle($request);
        $errors = $request->session()->get('errors');
        echo json_encode([
            'connection_id' => $connectionId,
            'status' => $response->getStatusCode(),
            'location' => $response->headers->get('Location'),
            'row_errors' => $errors ? $errors->getBag('default')->get('pending_variants.1.option_value_ids') : [],
        ], JSON_THROW_ON_ERROR);
        $kernel->terminate($request, $response);
    } catch (Throwable $exception) {
        fwrite(STDERR, 'WORKER: ' . get_class($exception) . ': ' . $exception->getMessage() . "\n");
        exit(1);
    }
    exit(0);
}

test('manual winner is visible to a waiting joint Save before it decides the whole batch', function () {
    if (getenv('STAGE_VARIANTS_MYSQL_CONCURRENCY') !== '1') {
        Assert::markTestSkipped('Explicit disposable stage-variants MySQL opt-in required.');
    }
    [$app, $holderId] = stageConcurrencyBoot(true);
    $socket = (string) getenv('DB_SOCKET');
    $directory = dirname($socket) . '/stage-barrier-' . bin2hex(random_bytes(12));
    if (! mkdir($directory, 0700)) {
        throw new RuntimeException('SETUP: cannot create private barrier.');
    }
    $holder = $app['db']->connection('mysql');
    $process = null;
    $product = $brand = $unit = $category = $winner = $editor = null;
    try {
        if ($holder->transactionLevel() !== 0) {
            throw new RuntimeException('SETUP: fixture must not run in a wrapped transaction.');
        }
        Permission::findOrCreate(PermissionsEnum::PRODUCTS_EDIT->value, 'web');
        $winner = User::factory()->create();
        $editor = User::factory()->create();
        $winner->givePermissionTo(PermissionsEnum::PRODUCTS_EDIT);
        $editor->givePermissionTo(PermissionsEnum::PRODUCTS_EDIT);
        $brand = Brand::factory()->create();
        $unit = MeasurementUnit::factory()->create();
        $category = Category::factory()->create();
        $product = Product::factory()->create([
            'brand_id' => $brand->id, 'measurement_unit_id' => $unit->id, 'description' => 'Original description',
        ]);
        $product->categories()->attach($category);
        $color = ProductOption::factory()->create(['product_id' => $product->id, 'name' => 'Color']);
        $size = ProductOption::factory()->create(['product_id' => $product->id, 'name' => 'Size']);
        $red = ProductOptionValue::factory()->create(['product_option_id' => $color->id, 'value' => 'Rojo']);
        $blue = ProductOptionValue::factory()->create(['product_option_id' => $color->id, 'value' => 'Azul']);
        $small = ProductOptionValue::factory()->create(['product_option_id' => $size->id, 'value' => 'S']);
        $medium = ProductOptionValue::factory()->create(['product_option_id' => $size->id, 'value' => 'M']);
        $app['config']->set('database.connections.stage_observer', $app['config']->get('database.connections.mysql'));
        $app['config']->set('database.connections.stage_fresh', $app['config']->get('database.connections.mysql'));
        $observer = $app['db']->connection('stage_observer');
        $observerId = stageConcurrencyConnectionId($observer, $socket);
        if ($holderId === $observerId || $observer->table('products')->where('id', $product->id)->count() !== 1) {
            throw new RuntimeException('SETUP: fixtures are not committed on an independent observer.');
        }
        $holder->beginTransaction();
        $holder->table('products')->where('id', $product->id)->lockForUpdate()->first();
        $app['auth']->guard('web')->onceUsingId($winner->id);
        $edit = $app['url']->route('products.edit', $product);
        $request = Request::create($app['url']->route('variant.store', $product), 'POST', [
            'option_value_ids' => [$blue->id, $small->id],
        ], [], [], ['HTTP_REFERER' => $edit]);
        $kernel = $app->make(Kernel::class);
        $response = $kernel->handle($request);
        $errors = $request->session()->get('errors');
        if ($response->getStatusCode() !== 302 || $response->headers->get('Location') !== $edit
            || ($errors && $errors->getBag('default')->any())) {
            throw new RuntimeException('SETUP: winning manual Web request failed.');
        }
        $winningVariant = $holder->table('product_variants')->where('product_id', $product->id)->sole();
        $winningIds = $holder->table('product_variant_option_values')->where('product_variant_id', $winningVariant->id)
            ->orderBy('product_option_value_id')->pluck('product_option_value_id')->map(fn ($id) => (int) $id)->all();
        $expectedIds = [$blue->id, $small->id];
        sort($expectedIds);
        if ($winningIds !== $expectedIds || $observer->table('product_variants')->where('product_id', $product->id)->exists()) {
            throw new RuntimeException('SETUP: uncommitted winning tuple or observer visibility invalid.');
        }
        $process = new Process([
            PHP_BINARY, __FILE__, '--stage-variants-save-worker', $directory, (string) $editor->id,
            (string) $product->id, (string) $red->id, (string) $blue->id, (string) $small->id, (string) $medium->id,
        ], $app->basePath(), null, null, 45);
        $process->start();
        $deadline = microtime(true) + 20;
        $workerId = null;
        while (true) {
            clearstatcache();
            if ($workerId === null && is_file($directory . '/connection')) {
                $marker = file_get_contents($directory . '/connection');
                if ($marker === false || ! ctype_digit($marker)) {
                    throw new RuntimeException('BARRIER: invalid connection marker.');
                }
                $workerId = (int) $marker;
                if ($workerId === $holderId || $workerId === $observerId || $holderId === $observerId) {
                    throw new RuntimeException('BARRIER: connections not independent.');
                }
            }
            $lock = $workerId === null ? null : $observer->selectOne(
                'SELECT l.LOCK_DATA AS lock_data FROM performance_schema.data_lock_waits w JOIN performance_schema.data_locks l ON l.ENGINE_LOCK_ID=w.REQUESTING_ENGINE_LOCK_ID JOIN performance_schema.threads x ON x.THREAD_ID=w.REQUESTING_THREAD_ID JOIN information_schema.innodb_trx y ON y.trx_id=w.BLOCKING_ENGINE_TRANSACTION_ID WHERE x.PROCESSLIST_ID=? AND y.trx_mysql_thread_id=? AND l.OBJECT_SCHEMA=DATABASE() AND l.OBJECT_NAME=? AND l.INDEX_NAME=? AND l.LOCK_DATA=?',
                [$workerId, $holderId, 'products', 'PRIMARY', (string) $product->id],
            );
            if ($lock !== null) {
                break;
            }
            if (! $process->isRunning()) {
                throw new RuntimeException('BARRIER: worker ended before observable product wait: ' . $process->getErrorOutput() . $process->getOutput());
            }
            if (microtime(true) >= $deadline) {
                throw new RuntimeException('BARRIER: exact product-row wait not observed.');
            }
            usleep(10000);
        }
        fwrite(STDERR, "EVIDENCE: committed fixtures; distinct connections; winning tuple invisible; exact product wait observed\n");
        $holder->commit();
        $kernel->terminate($request, $response);
        $process->wait();
        if (! $process->isSuccessful()) {
            throw new RuntimeException('WORKER: failed after winner commit: ' . $process->getErrorOutput() . $process->getOutput());
        }
        $result = json_decode($process->getOutput(), true, 512, JSON_THROW_ON_ERROR);
        $fresh = $app['db']->connection('stage_fresh');
        $freshId = stageConcurrencyConnectionId($fresh, $socket);
        expect($freshId)->not->toBe($holderId)->not->toBe($observerId)->not->toBe($workerId)
            ->and($result['connection_id'])->toBe($workerId);
        fwrite(STDERR, "EVIDENCE: fresh observer connected after real winner commit; checking product contract\n");
        $variants = $fresh->table('product_variants')->where('product_id', $product->id)->get();
        expect($result['status'])->toBe(302)
            ->and($result['location'])->toBe($edit)
            ->and($result['row_errors'])->not->toBeEmpty()
            ->and($fresh->table('products')->where('id', $product->id)->value('description'))->toBe('Original description')
            ->and($variants)->toHaveCount(1)
            ->and($variants->pluck('id')->map(fn ($id) => (int) $id)->all())->toBe([(int) $winningVariant->id])
            ->and($fresh->table('product_variant_option_values')->whereIn('product_option_value_id', [$red->id, $blue->id, $small->id, $medium->id])->count())->toBe(2)
            ->and($fresh->table('product_variant_option_values')->where('product_variant_id', $winningVariant->id)
                ->orderBy('product_option_value_id')->pluck('product_option_value_id')->map(fn ($id) => (int) $id)->all())->toBe($expectedIds);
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
        foreach ([$winner, $editor] as $user) {
            if ($user !== null) {
                $holder->table('model_has_permissions')->where('model_type', User::class)->where('model_id', $user->id)->delete();
                $holder->table('users')->where('id', $user->id)->delete();
            }
        }
        if ($category !== null) {
            $holder->table('categories')->where('id', $category->id)->delete();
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

test('serialized catalog Web writers preserve complete combinations', function (string $order) {
    if (getenv('STAGE_VARIANTS_MYSQL_CONCURRENCY') !== '1') {
        Assert::markTestSkipped('Explicit disposable stage-variants MySQL opt-in required.');
    }
    [$app, $holderId] = stageConcurrencyBoot(true);
    $socket = (string) getenv('DB_SOCKET');
    $directory = dirname($socket) . '/stage-barrier-' . bin2hex(random_bytes(12));
    if (! mkdir($directory, 0700)) {
        throw new RuntimeException('SETUP: cannot create matrix barrier.');
    }
    $holder = $app['db']->connection('mysql');
    $process = null;
    $product = $brand = $unit = $category = $winner = $loser = null;
    try {
        if ($holder->transactionLevel() !== 0) {
            throw new RuntimeException('SETUP: matrix fixtures require committed records, not a test transaction.');
        }
        Permission::findOrCreate(PermissionsEnum::PRODUCTS_EDIT->value, 'web');
        Permission::findOrCreate(PermissionsEnum::PRODUCTS_DELETE->value, 'web');
        $winner = User::factory()->create();
        $loser = User::factory()->create();
        $saveWins = in_array($order, ['save-manual', 'save-option'], true);
        $winner->givePermissionTo($saveWins ? PermissionsEnum::PRODUCTS_EDIT : PermissionsEnum::PRODUCTS_DELETE);
        $loser->givePermissionTo($order === 'save-option' ? PermissionsEnum::PRODUCTS_DELETE : PermissionsEnum::PRODUCTS_EDIT);
        $brand = Brand::factory()->create();
        $unit = MeasurementUnit::factory()->create();
        $category = Category::factory()->create();
        $product = Product::factory()->create([
            'brand_id' => $brand->id, 'measurement_unit_id' => $unit->id, 'description' => 'Original description',
        ]);
        $product->categories()->attach($category);
        $color = ProductOption::factory()->create(['product_id' => $product->id, 'name' => 'Color']);
        $size = ProductOption::factory()->create(['product_id' => $product->id, 'name' => 'Size']);
        $red = ProductOptionValue::factory()->create(['product_option_id' => $color->id, 'value' => 'Rojo']);
        $blue = ProductOptionValue::factory()->create(['product_option_id' => $color->id, 'value' => 'Azul']);
        $small = ProductOptionValue::factory()->create(['product_option_id' => $size->id, 'value' => 'S']);
        $medium = ProductOptionValue::factory()->create(['product_option_id' => $size->id, 'value' => 'M']);
        $app['config']->set('database.connections.stage_matrix_observer', $app['config']->get('database.connections.mysql'));
        $app['config']->set('database.connections.stage_matrix_fresh', $app['config']->get('database.connections.mysql'));
        $observer = $app['db']->connection('stage_matrix_observer');
        $observerId = stageConcurrencyConnectionId($observer, $socket);
        if ($holderId === $observerId || $observer->table('products')->where('id', $product->id)->count() !== 1
            || $observer->table('product_option_values')->whereIn('id', [$red->id, $blue->id, $small->id, $medium->id])->count() !== 4) {
            throw new RuntimeException('SETUP: matrix fixtures are not independently committed.');
        }
        $holder->beginTransaction();
        $holder->table('products')->where('id', $product->id)->lockForUpdate()->first();
        $app['auth']->guard('web')->onceUsingId($winner->id);
        $edit = $app['url']->route('products.edit', $product);
        if ($saveWins) {
            $url = $app['url']->route('products.update', $product);
            $method = 'PUT';
            $data = [
                'description' => 'Winner description',
                'pending_variants' => [['option_value_ids' => [$red->id, $small->id]]],
            ];
        } elseif ($order === 'value-save') {
            $url = $app['url']->route('value.destroy', ['product' => $product, 'option' => $color, 'value' => $red]);
            $method = 'DELETE';
            $data = ['require_remaining_value' => true];
        } else {
            $url = $app['url']->route('option.destroy', ['product' => $product, 'option' => $color]);
            $method = 'DELETE';
            $data = [];
        }
        $request = Request::create($url, $method, $data, [], [], ['HTTP_REFERER' => $edit]);
        $kernel = $app->make(Kernel::class);
        $response = $kernel->handle($request);
        $errors = $request->session()->get('errors');
        if ($response->getStatusCode() !== 302 || $response->headers->get('Location') !== $edit
            || ($errors && $errors->getBag('default')->any())) {
            throw new RuntimeException('SETUP: matrix winning Web request did not return its successful Edit response.');
        }
        $winnerRows = $holder->table('product_variants')->where('product_id', $product->id)->get();
        $winnerId = null;
        $expectedTuple = [$red->id, $small->id];
        sort($expectedTuple);
        if ($saveWins) {
            if ($winnerRows->count() !== 1) {
                Assert::fail('PRODUCT RED before barrier: final Save did not create its selected Rojo/S winner.');
            }
            $winnerId = (int) $winnerRows->pluck('id')->sole();
            $tuple = $holder->table('product_variant_option_values')->where('product_variant_id', $winnerId)
                ->orderBy('product_option_value_id')->pluck('product_option_value_id')->map(fn ($id) => (int) $id)->all();
            if ($tuple !== $expectedTuple || $holder->table('products')->where('id', $product->id)->value('description') !== 'Winner description') {
                Assert::fail('PRODUCT RED before barrier: final Save did not persist its exact tuple and field together.');
            }
            if ($observer->table('product_variants')->where('product_id', $product->id)->exists()
                || $observer->table('products')->where('id', $product->id)->value('description') !== 'Original description') {
                throw new RuntimeException('SETUP: observer saw the uncommitted winning Save.');
            }
        } else {
            if ($holder->table('product_option_values')->where('id', $red->id)->exists()
                || ! $observer->table('product_option_values')->where('id', $red->id)->exists()) {
                throw new RuntimeException('SETUP: removal winner or precommit observer visibility invalid.');
            }
            if ($order === 'value-save' && ! $holder->table('product_option_values')->where('id', $blue->id)->exists()) {
                throw new RuntimeException('SETUP: value-removal winner did not preserve its sibling.');
            }
        }
        $mode = match ($order) {
            'save-manual' => 'manual',
            'save-option' => 'option',
            default => 'save',
        };
        $process = new Process([
            PHP_BINARY, __FILE__, '--stage-variants-matrix-worker', $directory, (string) $loser->id,
            (string) $product->id, (string) $red->id, (string) $blue->id, (string) $small->id,
            (string) $medium->id, (string) $color->id, $mode,
        ], $app->basePath(), null, null, 45);
        $process->start();
        $deadline = microtime(true) + 20;
        $workerId = null;
        while (true) {
            clearstatcache();
            if ($workerId === null && is_file($directory . '/connection')) {
                $marker = file_get_contents($directory . '/connection');
                if ($marker === false || ! ctype_digit($marker)) {
                    throw new RuntimeException('BARRIER: invalid matrix connection marker.');
                }
                $workerId = (int) $marker;
                if ($workerId === $holderId || $workerId === $observerId) {
                    throw new RuntimeException('BARRIER: matrix connections are not distinct.');
                }
            }
            $lock = $workerId === null ? null : $observer->selectOne(
                'SELECT l.LOCK_DATA AS lock_data FROM performance_schema.data_lock_waits w JOIN performance_schema.data_locks l ON l.ENGINE_LOCK_ID=w.REQUESTING_ENGINE_LOCK_ID JOIN performance_schema.threads x ON x.THREAD_ID=w.REQUESTING_THREAD_ID JOIN information_schema.innodb_trx y ON y.trx_id=w.BLOCKING_ENGINE_TRANSACTION_ID WHERE x.PROCESSLIST_ID=? AND y.trx_mysql_thread_id=? AND l.OBJECT_SCHEMA=DATABASE() AND l.OBJECT_NAME=? AND l.INDEX_NAME=? AND l.LOCK_DATA=?',
                [$workerId, $holderId, 'products', 'PRIMARY', (string) $product->id],
            );
            if ($lock !== null) {
                break;
            }
            if (! $process->isRunning()) {
                if (! is_file($directory . '/connection') || ! $process->isSuccessful()) {
                    throw new RuntimeException('BARRIER: matrix worker failed before wait: ' . $process->getErrorOutput() . $process->getOutput());
                }
                Assert::fail('PRODUCT RED before barrier: authenticated ' . $mode . ' request completed without waiting on the locked product; response: ' . $process->getOutput());
            }
            if (microtime(true) >= $deadline) {
                if (! is_file($directory . '/connection')) {
                    throw new RuntimeException('BARRIER: matrix worker did not publish its connection marker.');
                }
                Assert::fail('PRODUCT RED before barrier: ' . $mode . ' did not reach the exact locked product row.');
            }
            usleep(10000);
        }
        fwrite(STDERR, "EVIDENCE: {$order} winner uncommitted and exact product wait observed\n");
        $holder->commit();
        $kernel->terminate($request, $response);
        $process->wait();
        if (! $process->isSuccessful()) {
            throw new RuntimeException('WORKER: matrix request failed after commit: ' . $process->getErrorOutput() . $process->getOutput());
        }
        $result = json_decode($process->getOutput(), true, 512, JSON_THROW_ON_ERROR);
        $fresh = $app['db']->connection('stage_matrix_fresh');
        $freshId = stageConcurrencyConnectionId($fresh, $socket);
        expect($freshId)->not->toBe($holderId)->not->toBe($observerId)->not->toBe($workerId)
            ->and($result['connection_id'])->toBe($workerId)
            ->and($result['status'])->toBe(302)
            ->and($result['location'])->toBe($edit);
        fwrite(STDERR, "EVIDENCE: {$order} fresh postcommit observer; checking product contract\n");
        $variants = $fresh->table('product_variants')->where('product_id', $product->id)->get();
        if ($saveWins) {
            if ($order === 'save-option') {
                expect($result['option_errors'])->not->toBeEmpty();
            } else {
                expect($result['all_errors'])->toContain('A variant with this combination of option values already exists.');
            }
            expect($fresh->table('products')->where('id', $product->id)->value('description'))->toBe('Winner description')
                ->and($variants)->toHaveCount(1)
                ->and($variants->pluck('id')->map(fn ($id) => (int) $id)->all())->toBe([$winnerId])
                ->and($fresh->table('product_variant_option_values')->where('product_variant_id', $winnerId)
                    ->orderBy('product_option_value_id')->pluck('product_option_value_id')->map(fn ($id) => (int) $id)->all())->toBe($expectedTuple)
                ->and($fresh->table('product_variant_option_values')->whereIn('product_option_value_id', [$red->id, $blue->id, $small->id, $medium->id])->count())->toBe(2)
                ->and($fresh->table('product_options')->where('product_id', $product->id)->count())->toBe(2)
                ->and($fresh->table('product_option_values')->whereIn('id', [$red->id, $blue->id, $small->id, $medium->id])->count())->toBe(4);
        } else {
            expect($result['row_errors'])->not->toBeEmpty()
                ->and($fresh->table('products')->where('id', $product->id)->value('description'))->toBe('Original description')
                ->and($variants)->toHaveCount(0)
                ->and($fresh->table('product_variant_option_values')->whereIn('product_option_value_id', [$red->id, $blue->id, $small->id, $medium->id])->count())->toBe(0)
                ->and($fresh->table('product_option_values')->where('id', $red->id)->exists())->toBeFalse()
                ->and($fresh->table('product_option_values')->whereIn('id', [$small->id, $medium->id])->count())->toBe(2)
                ->and($fresh->table('product_options')->where('id', $size->id)->exists())->toBeTrue()
                ->and($fresh->table('product_options')->where('id', $color->id)->exists())->toBe($order === 'value-save')
                ->and($fresh->table('product_option_values')->where('id', $blue->id)->exists())->toBe($order === 'value-save');
        }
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
        foreach ([$winner, $loser] as $user) {
            if ($user !== null) {
                $holder->table('model_has_permissions')->where('model_type', User::class)->where('model_id', $user->id)->delete();
                $holder->table('users')->where('id', $user->id)->delete();
            }
        }
        if ($category !== null) {
            $holder->table('categories')->where('id', $category->id)->delete();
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
    'Save wins before manual duplicate' => ['save-manual'],
    'unused value removal wins before Save' => ['value-save'],
    'Save wins before whole-option removal' => ['save-option'],
    'unused whole-option removal wins before Save' => ['option-save'],
]);
