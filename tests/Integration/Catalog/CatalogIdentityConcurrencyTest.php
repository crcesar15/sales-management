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
use Illuminate\Database\Connection;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Bootstrap\HandleExceptions;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Assert;
use Spatie\Permission\Models\Permission;
use Symfony\Component\Process\Process;

function cat01IsLaravelHandler(mixed $handler, string $method): bool
{
    if (! $handler instanceof Closure) {
        return false;
    }
    $reflection = new ReflectionFunction($handler);

    return $reflection->getClosureThis() instanceof HandleExceptions
        && ($reflection->getStaticVariables()['method'] ?? null) === $method;
}

/** @return array{Application, int} */
function cat01Boot(bool $restoreCoordinatorHandlers = false): array
{
    $socket = getenv('DB_SOCKET');
    $root = getcwd();
    if ($root === false
        || getenv('CAT01_MYSQL_CONCURRENCY') !== '1'
        || getenv('APP_ENV') !== 'testing'
        || getenv('DB_CONNECTION') !== 'mysql'
        || getenv('DB_DATABASE') !== 'cat01_disposable'
        || getenv('DATABASE_URL') !== false
        || getenv('APP_CONFIG_CACHE') !== false
        || getenv('SESSION_DRIVER') !== 'array'
        || getenv('CACHE_DRIVER') !== 'array'
        || getenv('QUEUE_CONNECTION') !== 'sync'
        || ! is_string($socket)
        || ! preg_match('~^/tmp/opencode/cat01-mysql-probe\.[A-Za-z0-9]+/mysql\.sock$~D', $socket)
        || ! is_dir(dirname($socket))
        || is_link(dirname($socket))
        || realpath(dirname($socket)) !== dirname($socket)
        || ! function_exists('posix_geteuid')
        || fileowner(dirname($socket)) !== posix_geteuid()
        || (fileperms(dirname($socket)) & 0077) !== 0
        || filetype($socket) !== 'socket'
        || is_link($socket)
        || file_exists($root . '/.env')
        || file_exists($root . '/.env.testing')
        || file_exists($root . '/bootstrap/cache/config.php')) {
        throw new RuntimeException('CAT-01 safety guard rejected the process environment.');
    }
    require_once $root . '/vendor/autoload.php';
    $app = require $root . '/bootstrap/app.php';
    $previousError = null;
    $previousException = null;
    if ($restoreCoordinatorHandlers) {
        $previousError = set_error_handler(static fn (): bool => false);
        restore_error_handler();
        $previousException = set_exception_handler(static function (Throwable $exception): void {});
        restore_exception_handler();
    }
    try {
        $app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
    } finally {
        if ($restoreCoordinatorHandlers) {
            $currentError = set_error_handler(static fn (): bool => false);
            restore_error_handler();
            if ($currentError !== $previousError && cat01IsLaravelHandler($currentError, 'handleError')) {
                restore_error_handler();
            }
            $currentException = set_exception_handler(static function (Throwable $exception): void {});
            restore_exception_handler();
            if ($currentException !== $previousException && cat01IsLaravelHandler($currentException, 'handleException')) {
                restore_exception_handler();
            }
        }
    }
    $config = $app['config'];
    if (realpath($app->basePath()) !== $root
        || ! $app->environment('testing')
        || $app->configurationIsCached()
        || $config->get('database.default') !== 'mysql'
        || $config->get('database.connections.mysql.driver') !== 'mysql'
        || $config->get('database.connections.mysql.unix_socket') !== $socket
        || $config->get('database.connections.mysql.database') !== 'cat01_disposable'
        || $config->get('database.connections.mysql.url') !== null
        || $config->get('session.driver') !== 'array'
        || $config->get('cache.default') !== 'array'
        || $config->get('queue.default') !== 'sync') {
        throw new RuntimeException('CAT-01 safety guard rejected effective Laravel configuration.');
    }
    $connection = $app['db']->connection('mysql');
    $server = $connection->selectOne('SELECT CONNECTION_ID() AS id, @@skip_networking AS offline, @@datadir AS directory, DATABASE() AS schema_name');
    if ($server === null || (int) $server->offline !== 1 || $server->directory !== dirname($socket) . '/data/'
        || $server->schema_name !== 'cat01_disposable') {
        throw new RuntimeException('CAT-01 safety guard rejected the MySQL server.');
    }

    return [$app, (int) $server->id];
}

function cat01ConnectionId(Connection $connection, string $socket): int
{
    $server = $connection->selectOne('SELECT CONNECTION_ID() AS id, @@skip_networking AS offline, @@datadir AS directory, DATABASE() AS schema_name');
    if ($server === null || (int) $server->offline !== 1 || $server->directory !== dirname($socket) . '/data/'
        || $server->schema_name !== 'cat01_disposable') {
        throw new RuntimeException('CAT-01 safety guard rejected the additional MySQL connection.');
    }

    return (int) $server->id;
}

final class CatalogIdentityConcurrencyTest
{
    public function __construct(private readonly string $directory, private readonly string $index) {}

    public function handle(Request $request, Closure $next): mixed
    {
        if (file_put_contents($this->directory . '/ready-' . $this->index, 'ready', LOCK_EX) === false) {
            throw new RuntimeException('Could not signal route entry.');
        }
        $deadline = microtime(true) + 20;
        while (! is_file($this->directory . '/release')) {
            if (microtime(true) >= $deadline) {
                throw new RuntimeException('Request barrier timed out.');
            }
            usleep(10000);
            clearstatcache();
        }

        return $next($request);
    }
}

if (isset($argv[1]) && in_array($argv[1], ['--cat01-worker', '--cat01-product-worker', '--cat01-late-worker', '--cat01-case-worker'], true)) {
    try {
        $caseMode = $argv[1] === '--cat01-case-worker';
        if (count($argv) !== ($caseMode ? 10 : 8)) {
            throw new RuntimeException('Invalid worker arguments.');
        }
        [$app, $connectionId] = cat01Boot();
        [$directory, $index, $userId, $productId, $valueId, $barcode] = array_slice($argv, 2, 6);
        $socketDirectory = dirname((string) getenv('DB_SOCKET'));
        if (! preg_match('~^' . preg_quote($socketDirectory, '~') . '/barrier-[a-f0-9]{24}$~D', $directory)
            || ! is_dir($directory) || is_link($directory)
            || realpath($directory) !== $directory
            || fileowner($directory) !== posix_geteuid()
            || (fileperms($directory) & 0077) !== 0
            || ! in_array($index, ['0', '1'], true)) {
            throw new RuntimeException('Invalid private worker barrier.');
        }
        $lateMode = $argv[1] === '--cat01-late-worker';
        $productMode = $argv[1] === '--cat01-product-worker' || $lateMode;
        if ($lateMode && file_put_contents($directory . '/connection-' . $index, (string) $connectionId, LOCK_EX) === false) {
            throw new RuntimeException('Could not publish the guarded worker connection.');
        }
        $routeName = $productMode ? 'products.store' : 'variant.store';
        $route = $app['router']->getRoutes()->getByName($routeName);
        if (! $route) {
            throw new RuntimeException('The manual variant route is missing.');
        }
        $app->instance(CatalogIdentityConcurrencyTest::class, new CatalogIdentityConcurrencyTest($directory, $index));
        $route->middleware(CatalogIdentityConcurrencyTest::class);
        $app['auth']->guard('web')->onceUsingId((int) $userId);
        if ($productMode) {
            $name = $lateMode
                ? 'CAT01 Late ' . $barcode
                : ($index === '0' ? 'CAT01 Jarabe ' . $barcode . ' pediátrico' : 'CAT01  JARABE ' . $barcode . ' PEDIATRICO');
            $url = $app['url']->route('products.store');
            $referer = $app['url']->route('products.create');
            $data = [
                'name' => $name,
                'brand_id' => (int) $productId,
                'measurement_unit_id' => (int) $valueId,
                'categories_ids' => [(int) $barcode],
                'status' => 'active',
                'has_variants' => true,
                'options' => [['name' => 'Size', 'values' => ['S', 'M']]],
                'variants' => [
                    ['option_values' => ['Size' => 'S'], 'identifier' => $lateMode ? 'CAT01-LATE-' . $barcode . '-FIRST' : 'CAT01-NAME-' . $barcode . '-' . $index . '-1'],
                    ['option_values' => ['Size' => 'M'], 'identifier' => $lateMode ? 'CAT01-LATE-' . $barcode . '-CONFLICT' : 'CAT01-NAME-' . $barcode . '-' . $index . '-2'],
                ],
            ];
        } else {
            $url = $app['url']->route('variant.store', ['product' => $productId]);
            $referer = $app['url']->route('products.edit', ['product' => $productId]);
            if ($caseMode) {
                [$field, $candidate] = array_slice($argv, 8, 2);
                if (! in_array($field, ['identifier', 'barcode'], true)) {
                    throw new RuntimeException('Invalid case-race code field.');
                }
                $data = ['option_value_ids' => [(int) $valueId], $field => $candidate];
            } else {
                $data = [
                    'option_value_ids' => [(int) $valueId],
                    'identifier' => 'CAT01-' . mb_substr($barcode, 6) . '-' . $index,
                    'barcode' => $barcode,
                ];
            }
        }
        $request = Request::create($url, 'POST', $data, [], [], ['HTTP_REFERER' => $referer]);
        $kernel = $app->make(Illuminate\Contracts\Http\Kernel::class);
        $response = $kernel->handle($request);
        $errors = $request->session()->get('errors');
        echo json_encode([
            'connection_id' => $connectionId,
            'status' => $response->getStatusCode(),
            'barcode_errors' => $errors ? $errors->getBag('default')->get('barcode') : [],
            'identifier_errors' => $errors ? $errors->getBag('default')->get('identifier') : [],
            'name_errors' => $errors ? $errors->getBag('default')->get('name') : [],
            'late_identifier_errors' => $errors ? $errors->getBag('default')->get('variants.1.identifier') : [],
            'all_errors' => $errors ? $errors->getBag('default')->all() : [],
        ], JSON_THROW_ON_ERROR);
        $kernel->terminate($request, $response);
    } catch (Throwable $e) {
        fwrite(STDERR, get_class($e) . ': ' . $e->getMessage() . "\n");
        exit(1);
    }
    exit(0);
}

test('concurrent manual variant requests cannot claim the same barcode twice', function () {
    if (getenv('CAT01_MYSQL_CONCURRENCY') !== '1') {
        Assert::markTestSkipped('Explicit disposable MySQL opt-in required.');
    }

    [$app] = cat01Boot(true);
    $directory = dirname((string) getenv('DB_SOCKET')) . '/barrier-' . bin2hex(random_bytes(12));
    if (! mkdir($directory, 0700)) {
        throw new RuntimeException('Could not create the private request barrier.');
    }

    $products = [];
    $values = [];
    $processes = [];
    $user = null;
    $barcode = 'CAT01-' . bin2hex(random_bytes(12));

    try {
        Permission::findOrCreate(PermissionsEnum::PRODUCTS_EDIT->value, 'web');
        $user = User::factory()->create();
        $user->givePermissionTo(PermissionsEnum::PRODUCTS_EDIT);
        $brand = Brand::factory()->create();
        $category = Category::factory()->create();
        $unit = MeasurementUnit::factory()->create();

        for ($i = 0; $i < 2; $i++) {
            $products[$i] = Product::factory()->create([
                'name' => 'CAT01 ' . $barcode . ' product ' . $i,
                'brand_id' => $brand->id,
                'measurement_unit_id' => $unit->id,
            ]);
            $products[$i]->categories()->attach($category);
            $option = ProductOption::factory()->create(['product_id' => $products[$i]->id, 'name' => 'Size']);
            $values[$i] = ProductOptionValue::factory()->create(['product_option_id' => $option->id, 'value' => 'M']);
        }

        $workingDirectory = getcwd();
        if ($workingDirectory === false) {
            throw new RuntimeException('Could not resolve the checkout directory.');
        }
        foreach ([0, 1] as $i) {
            $processes[$i] = new Process([
                PHP_BINARY, __FILE__, '--cat01-worker', $directory, (string) $i, (string) $user->id,
                (string) $products[$i]->id, (string) $values[$i]->id, $barcode,
            ], $workingDirectory, null, null, 45);
            $processes[$i]->start();
        }

        $deadline = microtime(true) + 20;
        while (! is_file($directory . '/ready-0') || ! is_file($directory . '/ready-1')) {
            foreach ($processes as $process) {
                if (! $process->isRunning()) {
                    throw new RuntimeException('Worker exited before the barrier: ' . $process->getErrorOutput() . $process->getOutput());
                }
            }
            if (microtime(true) >= $deadline) {
                throw new RuntimeException('Both requests did not reach the route barrier.');
            }
            usleep(10000);
            clearstatcache();
        }
        if (file_put_contents($directory . '/release', 'release', LOCK_EX) === false) {
            throw new RuntimeException('Could not release the route barrier.');
        }

        $results = [];
        foreach ($processes as $process) {
            $process->wait();
            if (! $process->isSuccessful()) {
                throw new RuntimeException('Worker failed: ' . $process->getErrorOutput() . $process->getOutput());
            }
            $results[] = json_decode($process->getOutput(), true, 512, JSON_THROW_ON_ERROR);
        }

        DB::purge('mysql');
        $fresh = DB::connection('mysql');
        $freshId = (int) $fresh->selectOne('SELECT CONNECTION_ID() AS id')->id;
        expect($results[0]['connection_id'])->not->toBe($results[1]['connection_id'])
            ->and($freshId)->not->toBe($results[0]['connection_id'])
            ->not->toBe($results[1]['connection_id']);

        $claims = $fresh->table('product_variants')->where('barcode', $barcode)->get();
        expect($claims)->toHaveCount(1);
        $claim = $claims->first();
        if ($claim === null) {
            throw new RuntimeException('The expected barcode claim was not found.');
        }
        $winner = (int) $claim->product_id === $products[0]->id ? 0 : 1;
        $loser = 1 - $winner;
        expect((int) $claim->product_id)->toBe($products[$winner]->id)
            ->and($results[$winner]['status'])->toBe(302)
            ->and($results[$winner]['all_errors'])->toBe([])
            ->and($results[$loser]['status'])->toBe(302)
            ->and($results[$loser]['barcode_errors'])->not->toBeEmpty()
            ->and(implode(' ', $results[$loser]['all_errors']))->not->toContain($products[$winner]->name)
            ->and($fresh->table('product_variants')->where('product_id', $products[$loser]->id)->count())->toBe(0)
            ->and($fresh->table('product_variant_option_values')->where('product_option_value_id', $values[$loser]->id)->count())->toBe(0)
            ->and($fresh->table('product_variant_option_values')->where('product_variant_id', $claim->id)->where('product_option_value_id', $values[$winner]->id)->count())->toBe(1);
    } finally {
        foreach ($processes as $process) {
            if ($process->isRunning()) {
                $process->stop(1);
            }
        }
        foreach (glob($directory . '/*') ?: [] as $file) {
            unlink($file);
        }
        rmdir($directory);
    }
});

test('concurrent manual variants reject case-equivalent claims without rewriting codes', function (string $field, bool $greek) {
    if (getenv('CAT01_MYSQL_CONCURRENCY') !== '1') {
        Assert::markTestSkipped('Explicit disposable MySQL opt-in required.');
    }

    [$app] = cat01Boot(true);
    $directory = dirname((string) getenv('DB_SOCKET')) . '/barrier-' . bin2hex(random_bytes(12));
    if (! mkdir($directory, 0700)) {
        throw new RuntimeException('Could not create the private request barrier.');
    }
    $products = [];
    $values = [];
    $processes = [];

    try {
        Permission::findOrCreate(PermissionsEnum::PRODUCTS_EDIT->value, 'web');
        $user = User::factory()->create();
        $user->givePermissionTo(PermissionsEnum::PRODUCTS_EDIT);
        $nonce = bin2hex(random_bytes(12));
        $brand = Brand::factory()->create(['name' => 'CAT01 brand ' . $nonce]);
        $category = Category::factory()->create(['name' => 'CAT01 category ' . $nonce]);
        $unit = MeasurementUnit::factory()->create([
            'name' => 'CAT01 unit ' . $nonce,
            'abbreviation' => 'C' . mb_substr($nonce, 0, 8),
        ]);
        $candidates = $greek
            ? ['Σ123', 'ς123']
            : ['ABC123-' . $category->id, 'abc123-' . $category->id];
        if ($greek) {
            $existing = $app['db']->connection('mysql')->table('product_variants')->pluck($field)->all();
            if (in_array($candidates[0], $existing, true) || in_array($candidates[1], $existing, true)) {
                throw new RuntimeException('Greek case-race fixture is not isolated from existing exact values.');
            }
        }

        for ($i = 0; $i < 2; $i++) {
            $products[$i] = Product::factory()->create([
                'name' => 'CAT01 case race ' . $category->id . ' product ' . $i,
                'brand_id' => $brand->id,
                'measurement_unit_id' => $unit->id,
            ]);
            $products[$i]->categories()->attach($category);
            $option = ProductOption::factory()->create(['product_id' => $products[$i]->id, 'name' => 'Size']);
            $values[$i] = ProductOptionValue::factory()->create(['product_option_id' => $option->id, 'value' => 'M']);
        }

        $workingDirectory = getcwd();
        if ($workingDirectory === false) {
            throw new RuntimeException('Could not resolve the checkout directory.');
        }
        foreach ([0, 1] as $i) {
            $processes[$i] = new Process([
                PHP_BINARY, __FILE__, '--cat01-case-worker', $directory, (string) $i, (string) $user->id,
                (string) $products[$i]->id, (string) $values[$i]->id, 'CAT01-CASE',
                $field, $candidates[$i],
            ], $workingDirectory, null, null, 45);
            $processes[$i]->start();
        }

        $deadline = microtime(true) + 20;
        while (! is_file($directory . '/ready-0') || ! is_file($directory . '/ready-1')) {
            foreach ($processes as $process) {
                if (! $process->isRunning()) {
                    throw new RuntimeException('Worker exited before the barrier: ' . $process->getErrorOutput() . $process->getOutput());
                }
            }
            if (microtime(true) >= $deadline) {
                throw new RuntimeException('Both case-race requests did not reach the route barrier.');
            }
            usleep(10000);
            clearstatcache();
        }
        if (file_put_contents($directory . '/release', 'release', LOCK_EX) === false) {
            throw new RuntimeException('Could not release the route barrier.');
        }

        $results = [];
        foreach ($processes as $process) {
            $process->wait();
            if (! $process->isSuccessful()) {
                throw new RuntimeException('Worker failed: ' . $process->getErrorOutput() . $process->getOutput());
            }
            $results[] = json_decode($process->getOutput(), true, 512, JSON_THROW_ON_ERROR);
        }

        $app['db']->purge('mysql');
        $fresh = $app['db']->connection('mysql');
        $freshId = cat01ConnectionId($fresh, (string) getenv('DB_SOCKET'));
        expect($results[0]['connection_id'])->not->toBe($results[1]['connection_id'])
            ->and($freshId)->not->toBe($results[0]['connection_id'])
            ->not->toBe($results[1]['connection_id']);

        $claims = $fresh->table('product_variants')->whereIn('product_id', [$products[0]->id, $products[1]->id])->get();
        expect($claims)->toHaveCount(1);
        $claim = $claims->first();
        if ($claim === null) {
            throw new RuntimeException('The expected case-equivalent claim was not found.');
        }
        $winner = (int) $claim->product_id === $products[0]->id ? 0 : 1;
        $loser = 1 - $winner;
        $otherField = $field === 'identifier' ? 'barcode' : 'identifier';
        expect((int) $claim->product_id)->toBe($products[$winner]->id)
            ->and($claim->{$field})->toBe($candidates[$winner])
            ->and($claim->{$otherField})->toBeNull()
            ->and($results[$winner]['status'])->toBe(302)
            ->and($results[$winner]['all_errors'])->toBe([])
            ->and($results[$loser]['status'])->toBe(302)
            ->and($results[$loser][$field . '_errors'])->not->toBeEmpty()
            ->and(implode(' ', $results[$loser]['all_errors']))->not->toContain($products[$winner]->name)
            ->and($fresh->table('product_variants')->where('product_id', $products[$loser]->id)->count())->toBe(0)
            ->and($fresh->table('product_variant_option_values')->where('product_option_value_id', $values[$loser]->id)->count())->toBe(0)
            ->and($fresh->table('product_variant_option_values')->where('product_variant_id', $claim->id)->where('product_option_value_id', $values[$winner]->id)->count())->toBe(1);
    } finally {
        foreach ($processes as $process) {
            if ($process->isRunning()) {
                $process->stop(1);
            }
        }
        if ($products !== []) {
            $app['db']->connection('mysql')->table('products')->whereIn('id', array_map(fn (Product $product): int => $product->id, $products))->delete();
        }
        foreach (glob($directory . '/*') ?: [] as $file) {
            unlink($file);
        }
        rmdir($directory);
    }
})->with([
    'ASCII identifier' => ['identifier', false],
    'ASCII barcode' => ['barcode', false],
    'Greek sigma identifier' => ['identifier', true],
    'Greek sigma barcode' => ['barcode', true],
]);

test('concurrent equivalent product registrations cannot claim the same brand identity twice', function () {
    if (getenv('CAT01_MYSQL_CONCURRENCY') !== '1') {
        Assert::markTestSkipped('Explicit disposable MySQL opt-in required.');
    }

    [$app] = cat01Boot(true);
    $directory = dirname((string) getenv('DB_SOCKET')) . '/barrier-' . bin2hex(random_bytes(12));
    if (! mkdir($directory, 0700)) {
        throw new RuntimeException('Could not create the private request barrier.');
    }
    $processes = [];

    try {
        Permission::findOrCreate(PermissionsEnum::PRODUCTS_CREATE->value, 'web');
        $user = User::factory()->create();
        $user->givePermissionTo(PermissionsEnum::PRODUCTS_CREATE);
        $brand = Brand::factory()->create();
        $category = Category::factory()->create();
        $unit = MeasurementUnit::factory()->create();
        $workingDirectory = getcwd();
        if ($workingDirectory === false) {
            throw new RuntimeException('Could not resolve the checkout directory.');
        }

        foreach ([0, 1] as $i) {
            $processes[$i] = new Process([
                PHP_BINARY, __FILE__, '--cat01-product-worker', $directory, (string) $i, (string) $user->id,
                (string) $brand->id, (string) $unit->id, (string) $category->id,
            ], $workingDirectory, null, null, 45);
            $processes[$i]->start();
        }

        $deadline = microtime(true) + 20;
        while (! is_file($directory . '/ready-0') || ! is_file($directory . '/ready-1')) {
            foreach ($processes as $process) {
                if (! $process->isRunning()) {
                    throw new RuntimeException('Worker exited before the barrier: ' . $process->getErrorOutput() . $process->getOutput());
                }
            }
            if (microtime(true) >= $deadline) {
                throw new RuntimeException('Both product requests did not reach the route barrier.');
            }
            usleep(10000);
            clearstatcache();
        }
        if (file_put_contents($directory . '/release', 'release', LOCK_EX) === false) {
            throw new RuntimeException('Could not release the route barrier.');
        }

        $results = [];
        foreach ($processes as $process) {
            $process->wait();
            if (! $process->isSuccessful()) {
                throw new RuntimeException('Worker failed: ' . $process->getErrorOutput() . $process->getOutput());
            }
            $results[] = json_decode($process->getOutput(), true, 512, JSON_THROW_ON_ERROR);
        }

        $app['db']->purge('mysql');
        $fresh = $app['db']->connection('mysql');
        $freshConnection = $fresh->selectOne('SELECT CONNECTION_ID() AS id');
        if ($freshConnection === null) {
            throw new RuntimeException('Could not identify the fresh verification connection.');
        }
        $freshId = (int) $freshConnection->id;
        expect($results[0]['connection_id'])->not->toBe($results[1]['connection_id'])
            ->and($freshId)->not->toBe($results[0]['connection_id'])
            ->not->toBe($results[1]['connection_id']);

        $claims = $fresh->table('products')->where('brand_id', $brand->id)->get();
        expect($claims)->toHaveCount(1);
        $claim = $claims->first();
        if ($claim === null) {
            throw new RuntimeException('The expected product identity claim was not found.');
        }
        $names = [
            'CAT01 Jarabe ' . $category->id . ' pediátrico',
            'CAT01  JARABE ' . $category->id . ' PEDIATRICO',
        ];
        $winner = array_search($claim->name, $names, true);
        if ($winner === false) {
            throw new RuntimeException('The saved product did not retain either submitted spelling.');
        }
        $loser = 1 - $winner;
        $winnerIds = ['CAT01-NAME-' . $category->id . '-' . $winner . '-1', 'CAT01-NAME-' . $category->id . '-' . $winner . '-2'];
        $loserIds = ['CAT01-NAME-' . $category->id . '-' . $loser . '-1', 'CAT01-NAME-' . $category->id . '-' . $loser . '-2'];
        $variants = $fresh->table('product_variants')->where('product_id', $claim->id)->whereIn('identifier', $winnerIds)->pluck('id');
        $options = $fresh->table('product_options')->where('product_id', $claim->id)->pluck('id');

        expect($results[$winner]['status'])->toBe(302)
            ->and($results[$winner]['all_errors'])->toBe([])
            ->and($results[$loser]['status'])->toBe(302)
            ->and($results[$loser]['name_errors'])->not->toBeEmpty()
            ->and($fresh->table('category_product')->where('category_id', $category->id)->where('product_id', $claim->id)->count())->toBe(1)
            ->and($fresh->table('category_product')->where('category_id', $category->id)->count())->toBe(1)
            ->and($variants)->toHaveCount(2)
            ->and($fresh->table('product_variants')->whereIn('identifier', $loserIds)->count())->toBe(0)
            ->and($options)->toHaveCount(1)
            ->and($fresh->table('product_option_values')->whereIn('product_option_id', $options)->count())->toBe(2)
            ->and($fresh->table('product_variant_option_values')->whereIn('product_variant_id', $variants)->count())->toBe(2);
    } finally {
        foreach ($processes as $process) {
            if ($process->isRunning()) {
                $process->stop(1);
            }
        }
        foreach (glob($directory . '/*') ?: [] as $file) {
            unlink($file);
        }
        rmdir($directory);
    }
});

test('a late identifier conflict rolls back an entire selected-variant product registration', function () {
    if (getenv('CAT01_MYSQL_CONCURRENCY') !== '1') {
        Assert::markTestSkipped('Explicit disposable MySQL opt-in required.');
    }

    [$app] = cat01Boot(true);
    $socket = (string) getenv('DB_SOCKET');
    $directory = dirname($socket) . '/barrier-' . bin2hex(random_bytes(12));
    if (! mkdir($directory, 0700)) {
        throw new RuntimeException('Could not create the private request barrier.');
    }
    $process = null;
    $competitor = null;
    $controlProduct = null;
    $brand = null;
    $category = null;

    try {
        Permission::findOrCreate(PermissionsEnum::PRODUCTS_CREATE->value, 'web');
        $user = User::factory()->create();
        $user->givePermissionTo(PermissionsEnum::PRODUCTS_CREATE);
        $brand = Brand::factory()->create();
        $category = Category::factory()->create();
        $unit = MeasurementUnit::factory()->create();
        $controlProduct = Product::factory()->create([
            'name' => 'CAT01 control ' . $category->id,
            'brand_id' => $brand->id,
            'measurement_unit_id' => $unit->id,
        ]);
        $controlProduct->categories()->attach($category);
        $firstCode = 'CAT01-LATE-' . $category->id . '-FIRST';
        $conflictingCode = 'CAT01-LATE-' . $category->id . '-CONFLICT';
        $candidateName = 'CAT01 Late ' . $category->id;

        $mysqlConfig = $app['config']->get('database.connections.mysql');
        $app['config']->set('database.connections.cat01_competitor', $mysqlConfig);
        $app['config']->set('database.connections.cat01_observer', $mysqlConfig);
        $app['config']->set('database.connections.cat01_fresh', $mysqlConfig);
        $competitor = $app['db']->connection('cat01_competitor');
        $observer = $app['db']->connection('cat01_observer');
        $competitorId = cat01ConnectionId($competitor, $socket);
        $observerId = cat01ConnectionId($observer, $socket);
        if ($competitorId === $observerId) {
            throw new RuntimeException('Competitor and observer must use independent connections.');
        }
        $observer->statement('SET SESSION TRANSACTION ISOLATION LEVEL READ UNCOMMITTED');
        $competitor->beginTransaction();
        $controlVariantId = $competitor->table('product_variants')->insertGetId([
            'product_id' => $controlProduct->id,
            'identifier' => $conflictingCode,
            'identifier_key' => 'cat01-late-' . $category->id . '-conflict',
            'price' => 10,
            'status' => 'active',
        ]);

        $workingDirectory = getcwd();
        if ($workingDirectory === false) {
            throw new RuntimeException('Could not resolve the checkout directory.');
        }
        $process = new Process([
            PHP_BINARY, __FILE__, '--cat01-late-worker', $directory, '0', (string) $user->id,
            (string) $brand->id, (string) $unit->id, (string) $category->id,
        ], $workingDirectory, null, null, 45);
        $process->start();
        $deadline = microtime(true) + 20;
        while (! is_file($directory . '/ready-0') || ! is_file($directory . '/connection-0')) {
            if (! $process->isRunning()) {
                throw new RuntimeException('Worker exited before route barrier: ' . $process->getErrorOutput() . $process->getOutput());
            }
            if (microtime(true) >= $deadline) {
                throw new RuntimeException('Worker did not reach the route barrier.');
            }
            usleep(10000);
            clearstatcache();
        }
        $workerIdText = file_get_contents($directory . '/connection-0');
        if ($workerIdText === false || ! ctype_digit($workerIdText)) {
            throw new RuntimeException('Worker connection marker is invalid.');
        }
        $workerId = (int) $workerIdText;
        if ($workerId === $competitorId || $workerId === $observerId) {
            throw new RuntimeException('Worker did not use an independent connection.');
        }
        if (file_put_contents($directory . '/release', 'release', LOCK_EX) === false) {
            throw new RuntimeException('Could not release the route barrier.');
        }

        $deadline = microtime(true) + 20;
        $lock = null;
        while ($lock === null) {
            if (! $process->isRunning()) {
                throw new RuntimeException('Worker exited before the intended late lock: ' . $process->getErrorOutput() . $process->getOutput());
            }
            $lock = $observer->selectOne(
                'SELECT l.INDEX_NAME AS index_name FROM performance_schema.data_lock_waits w JOIN performance_schema.data_locks l ON l.ENGINE_LOCK_ID=w.REQUESTING_ENGINE_LOCK_ID JOIN performance_schema.threads x ON x.THREAD_ID=w.REQUESTING_THREAD_ID JOIN information_schema.innodb_trx y ON y.trx_id=w.BLOCKING_ENGINE_TRANSACTION_ID WHERE x.PROCESSLIST_ID=? AND y.trx_mysql_thread_id=? AND l.OBJECT_SCHEMA=DATABASE() AND l.OBJECT_NAME=? AND l.INDEX_NAME=?',
                [$workerId, $competitorId, 'product_variants', 'product_variants_identifier_key_unique'],
            );
            if ($lock === null && microtime(true) >= $deadline) {
                throw new RuntimeException('The intended identifier-index wait was not observed; late-branch setup is unverified.');
            }
            if ($lock === null) {
                usleep(10000);
            }
        }

        $candidate = $observer->table('products')->where('brand_id', $brand->id)->where('name', $candidateName)->first();
        $firstVariant = $observer->table('product_variants')->where('identifier', $firstCode)->first();
        if ($candidate === null || $firstVariant === null || (int) $firstVariant->product_id !== (int) $candidate->id) {
            throw new RuntimeException('The lock was observed without the expected prior product and variant writes.');
        }
        $option = $observer->table('product_options')->where('product_id', $candidate->id)->first();
        if ($option === null
            || $observer->table('category_product')->where('product_id', $candidate->id)->where('category_id', $category->id)->count() !== 1
            || $observer->table('product_option_values')->where('product_option_id', $option->id)->count() !== 2
            || $observer->table('product_variant_option_values')->where('product_variant_id', $firstVariant->id)->count() !== 1) {
            throw new RuntimeException('The lock was observed without the expected prior category, option and variant association writes.');
        }
        expect($lock->index_name)->toBe('product_variants_identifier_key_unique')
            ->and((int) $firstVariant->product_id)->toBe((int) $candidate->id)
            ->and($observer->table('category_product')->where('product_id', $candidate->id)->where('category_id', $category->id)->count())->toBe(1)
            ->and($observer->table('product_option_values')->where('product_option_id', $option->id)->count())->toBe(2)
            ->and($observer->table('product_variant_option_values')->where('product_variant_id', $firstVariant->id)->count())->toBe(1);

        $competitor->commit();
        $process->wait();
        if (! $process->isSuccessful()) {
            throw new RuntimeException('Worker failed after the competing commit: ' . $process->getErrorOutput() . $process->getOutput());
        }
        $result = json_decode($process->getOutput(), true, 512, JSON_THROW_ON_ERROR);
        $fresh = $app['db']->connection('cat01_fresh');
        $freshId = cat01ConnectionId($fresh, $socket);
        expect($freshId)->not->toBe($competitorId)->not->toBe($observerId)->not->toBe($workerId)
            ->and($result['connection_id'])->toBe($workerId)
            ->and($result['status'])->toBe(302)
            ->and($result['late_identifier_errors'])->not->toBeEmpty()
            ->and($fresh->table('product_variants')->where('id', $controlVariantId)->where('product_id', $controlProduct->id)->where('identifier', $conflictingCode)->count())->toBe(1)
            ->and($fresh->table('products')->where('id', $candidate->id)->count())->toBe(0)
            ->and($fresh->table('product_variants')->where('id', $firstVariant->id)->count())->toBe(0)
            ->and($fresh->table('product_options')->where('id', $option->id)->count())->toBe(0)
            ->and($fresh->table('product_option_values')->where('product_option_id', $option->id)->count())->toBe(0)
            ->and($fresh->table('product_variant_option_values')->where('product_variant_id', $firstVariant->id)->count())->toBe(0)
            ->and($fresh->table('category_product')->where('product_id', $candidate->id)->count())->toBe(0);
    } finally {
        if ($process !== null && $process->isRunning()) {
            $process->stop(1);
        }
        if ($competitor !== null && $competitor->transactionLevel() > 0) {
            $competitor->rollBack();
        }
        if ($brand !== null && $category !== null) {
            $app['db']->connection('mysql')->table('products')
                ->where('brand_id', $brand->id)
                ->whereIn('name', ['CAT01 control ' . $category->id, 'CAT01 Late ' . $category->id])
                ->delete();
        }
        foreach (glob($directory . '/*') ?: [] as $file) {
            unlink($file);
        }
        rmdir($directory);
    }
});
