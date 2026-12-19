<?php

declare(strict_types=1);

use App\Enums\RolesEnum;
use App\Http\Middleware\Authenticate;
use App\Http\Middleware\EncryptCookies;
use App\Http\Middleware\EnsureAccountAccess;
use App\Http\Middleware\HandleInertiaRequests;
use App\Http\Middleware\PreventRequestForgery;
use App\Http\Middleware\RedirectIfAuthenticated;
use App\Services\AccountAccessService;
use App\Services\UserService;
use Illuminate\Auth\SessionGuard;
use Illuminate\Container\Container;
use Illuminate\Contracts\Console\Kernel as ConsoleKernel;
use Illuminate\Contracts\Http\Kernel;
use Illuminate\Database\DatabaseManager;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Bootstrap\LoadConfiguration;
use Illuminate\Http\Request;
use Illuminate\Routing\Route as RoutingRoute;
use Illuminate\Routing\Router;
use Illuminate\Session\Middleware\StartSession;
use Psr\Log\NullLogger;
use Spatie\Permission\Models\Role;
use Symfony\Component\Console\Output\BufferedOutput;

/*
 * Readiness is separate from provisioning and narrowly confined dispatch.
 * Every request bootstraps and verifies its own kernel.
 */
/** @phpstan-assert true $condition */
function auth01Require(bool $condition): void
{
    if (! $condition) {
        throw new RuntimeException('Readiness prerequisite unavailable.');
    }
}

function auth01RequireUserService(mixed $service, string $failure): UserService
{
    if (! $service instanceof UserService) {
        throw new RuntimeException($failure);
    }

    return $service;
}

/** @param list<string> $expected */
function auth01RequireConnections(DatabaseManager $db, array $expected): void
{
    auth01Require(array_keys($db->getConnections()) === $expected);
}

function auth01Directory(string $path): void
{
    $stat = lstat($path);
    auth01Require($stat !== false && ! is_link($path) && is_dir($path) && realpath($path) === $path);
    auth01Require(function_exists('posix_geteuid') && $stat['uid'] === posix_geteuid());
    auth01Require(($stat['mode'] & 0077) === 0);
}

function auth01ValidateScratch(string $scratch): void
{
    clearstatcache(true);
    auth01Require(preg_match('#^/tmp/(?:opencode/)?auth01-browser-[A-Za-z0-9]{6}$#D', $scratch) === 1);
    $parent = dirname($scratch);
    $parentStat = lstat($parent);
    if ($parentStat === false) {
        throw new RuntimeException('Readiness prerequisite unavailable.');
    }
    auth01Require(! is_link($parent) && is_dir($parent) && realpath($parent) === $parent);
    if ($parent === '/tmp/opencode') {
        auth01Require(function_exists('posix_getuid') && function_exists('posix_geteuid')
            && $parentStat['uid'] === posix_getuid() && $parentStat['uid'] === posix_geteuid()
            && ($parentStat['mode'] & 0022) === 0);
    } else {
        auth01Require($parent === '/tmp' && PHP_OS_FAMILY === 'Linux' && $parentStat['uid'] === 0 && ($parentStat['mode'] & 07777) === 01777);
    }
    $scratchStat = lstat($scratch);
    auth01Require(function_exists('posix_getuid') && $scratchStat !== false && $scratchStat['uid'] === posix_getuid() && ($scratchStat['mode'] & 07777) === 0700);
    auth01Directory($scratch);
}

function auth01Configuration(Application $app, string $scratch, string $database, string $url): void
{
    $config = $app->make('config');
    auth01Require($app->publicPath() === $scratch . '/public');
    auth01Require($config->get('app.env') === 'testing' && $config->get('app.url') === $url);
    auth01Require($config->get('database.default') === 'sqlite');
    auth01Require($config->get('database.connections.sqlite.driver') === 'sqlite');
    auth01Require(in_array($config->get('database.connections.sqlite.url'), [null, ''], true));
    auth01Require($config->get('database.connections.sqlite.read') === null);
    auth01Require($config->get('database.connections.sqlite.write') === null);
    auth01Require($config->get('database.connections.sqlite.database') === $database);
    auth01Require(in_array($config->get('activitylog.database_connection'), [null, 'sqlite'], true));
    auth01Require($config->get('session.driver') === 'file');
    auth01Require($config->get('session.files') === $scratch . '/storage/framework/sessions');
    auth01Require($config->get('view.compiled') === $scratch . '/storage/framework/views');
    auth01Require($config->get('cache.default') === 'array');
    auth01Require($config->get('mail.default') === 'array');
    auth01Require($config->get('queue.default') === 'sync');
}

function auth01RequireRoute(mixed $route): RoutingRoute
{
    auth01Require($route instanceof RoutingRoute);

    return $route;
}

function auth01RouteOrder(Router $router, RoutingRoute $route, bool $sanctum, bool $inertia): void
{
    $stack = $router->gatherRouteMiddleware($route);
    $identity = array_search(Authenticate::class . ($sanctum ? ':sanctum' : ''), $stack, true);
    $access = array_search(EnsureAccountAccess::class, $stack, true);
    auth01Require($identity !== false && $access !== false && $identity < $access);
    if ($inertia) {
        $shared = array_search(HandleInertiaRequests::class, $stack, true);
        auth01Require($shared !== false && $access < $shared);
    }
}

function auth01SessionIdentityOrder(Container $app, Router $router, RoutingRoute $route): void
{
    auth01Require($app->make('config')->get('sanctum.guard') === ['web']);
    $stack = $router->gatherRouteMiddleware($route);
    $cookies = array_search(EncryptCookies::class, $stack, true);
    $session = array_search(StartSession::class, $stack, true);
    $identity = array_search(Authenticate::class . ':sanctum', $stack, true);
    auth01Require($cookies !== false && $session !== false && $identity !== false && $cookies < $session && $session < $identity);
    auth01RouteOrder($router, $route, true, true);
}

function auth01VerifiedKernel(string $scratch, string $database, string $url): Kernel
{
    $root = dirname(__DIR__, 2);
    require_once $root . '/vendor/autoload.php';
    auth01Require(class_exists(EnsureAccountAccess::class) && class_exists(AccountAccessService::class));
    $app = require $root . '/bootstrap/app.php';
    $app->useEnvironmentPath($scratch . '/environment');
    $app->usePublicPath($scratch . '/public');
    $app->useStoragePath($scratch . '/storage');
    auth01Require(! $app->configurationIsCached());
    (new LoadConfiguration)->bootstrap($app);
    auth01Configuration($app, $scratch, $database, $url);

    $kernel = $app->make(Kernel::class);
    $kernel->bootstrap();
    auth01Configuration($app, $scratch, $database, $url);
    $router = $app->make('router');
    auth01Require(($router->getMiddleware()['account.access'] ?? null) === EnsureAccountAccess::class);
    $web = $router->getRoutes()->getByName('home');
    $versioned = $router->getRoutes()->getByName('api.v1.users');
    $identity = null;
    foreach ($router->getRoutes()->getRoutes() as $route) {
        if ($route->uri() === 'api/user' && in_array('GET', $route->methods(), true)) {
            $identity = $route;
            break;
        }
    }
    $web = auth01RequireRoute($web);
    $versioned = auth01RequireRoute($versioned);
    $identity = auth01RequireRoute($identity);
    auth01RouteOrder($router, $web, false, true);
    auth01SessionIdentityOrder($app, $router, $identity);
    auth01RouteOrder($router, $versioned, true, false);

    // This pure decision and route order do not prove middleware invocation,
    // fresh-session binding, or the absence of rebinding. Those require
    // independent review of the installed control and subsequent verification.
    auth01Require(is_callable([AccountAccessService::class, 'acceptsBrowserGeneration']));
    auth01Require(AccountAccessService::acceptsBrowserGeneration(null, null) === true);
    auth01Require(AccountAccessService::acceptsBrowserGeneration('synthetic-generation-current', 'synthetic-generation-current') === true);
    auth01Require(AccountAccessService::acceptsBrowserGeneration('synthetic-generation-current', null) === false);
    auth01Require(AccountAccessService::acceptsBrowserGeneration('synthetic-generation-current', 'synthetic-generation-previous') === false);

    return $kernel;
}

try {
    $provision = PHP_SAPI === 'cli' && ($argv ?? []) === [__FILE__, '--provision'];
    $replacement = PHP_SAPI === 'cli' && ($argv ?? []) === [__FILE__, '--prepare-account-replacement'];
    $effects = PHP_SAPI === 'cli' && ($argv ?? []) === [__FILE__, '--observe-effects'];
    $accountOperations = [
        '--observe-accounts' => 'observe',
        '--prepare-inactive-account' => 'inactive',
        '--prepare-archived-account' => 'archived',
    ];
    $accountOperation = null;
    if (PHP_SAPI === 'cli' && count($argv ?? []) === 2 && $argv[0] === __FILE__) {
        $accountOperation = $accountOperations[$argv[1]] ?? null;
    }
    $url = getenv('APP_URL');
    if (! is_string($url)) {
        throw new RuntimeException('Readiness prerequisite unavailable.');
    }
    $challenge = null;
    if (! $provision && ! $replacement && ! $effects && $accountOperation === null) {
        auth01Require(PHP_SAPI === 'cli-server');
        auth01Require(($_SERVER['REMOTE_ADDR'] ?? '') === '127.0.0.1');
        auth01Require(($_SERVER['SERVER_NAME'] ?? '') === '127.0.0.1');
        auth01Require(! isset($_SERVER['SERVER_ADDR']) || $_SERVER['SERVER_ADDR'] === '127.0.0.1');
        $port = (string) ($_SERVER['SERVER_PORT'] ?? '');
        auth01Require(preg_match('/^[1-9][0-9]{0,4}$/D', $port) === 1 && (int) $port <= 65535);
        auth01Require($url === 'http://127.0.0.1:' . $port);
        auth01Require(($_SERVER['HTTP_HOST'] ?? '') === '127.0.0.1:' . $port);
        auth01Require(! isset($_SERVER['HTTP_ORIGIN']) || $_SERVER['HTTP_ORIGIN'] === $url);
        $challenge = getenv('AUTH01_CHALLENGE');
        auth01Require(is_string($challenge) && preg_match('/^[a-f0-9]{64}$/D', $challenge) === 1);
        auth01Require(hash_equals($challenge, $_SERVER['HTTP_X_AUTH01_CHALLENGE'] ?? ''));
    }

    $scratch = getenv('AUTH01_SCRATCH');
    if (! is_string($scratch)) {
        throw new RuntimeException('Readiness prerequisite unavailable.');
    }
    auth01ValidateScratch($scratch);
    foreach ([$scratch, $scratch . '/environment', $scratch . '/public', $scratch . '/storage', $scratch . '/storage/framework', $scratch . '/storage/framework/sessions', $scratch . '/storage/framework/views', $scratch . '/storage/logs'] as $directory) {
        auth01Directory($directory);
    }
    $database = $scratch . '/isolated.sqlite';
    $stat = lstat($database);
    auth01Require($stat !== false && is_file($database) && ! is_link($database) && realpath($database) === $database);
    auth01Require($stat['uid'] === posix_geteuid() && $stat['nlink'] === 1 && ($stat['mode'] & 0077) === 0);
    auth01Require((string) $stat['dev'] === getenv('AUTH01_DB_DEV') && (string) $stat['ino'] === getenv('AUTH01_DB_INO'));
    auth01Require(getenv('DB_CONNECTION') === 'sqlite' && getenv('DB_DATABASE') === $database && getenv('DATABASE_URL') === '');
    auth01Require(getenv('APP_ENV') === 'testing' && getenv('LARAVEL_STORAGE_PATH') === $scratch . '/storage');
    auth01Require(preg_match('#^http://127[.]0[.]0[.]1:[0-9]{1,5}$#D', $url) === 1);
    auth01Require(getenv('APP_CONFIG_CACHE') === $scratch . '/absent-config.php' && ! file_exists($scratch . '/absent-config.php'));
    auth01Require(! file_exists($scratch . '/environment/.env') && ! file_exists($scratch . '/environment/.env.testing'));

    $kernel = auth01VerifiedKernel($scratch, $database, $url);
    if ($replacement || in_array($accountOperation, ['inactive', 'archived'], true)) {
        Container::getInstance()->instance('request', Request::create($url, 'GET'));
    }
    if ($effects) {
        $pipe = fopen('php://fd/3', 'wb');
        $pipeStat = $pipe === false ? false : fstat($pipe);
        auth01Require($pipe !== false && $pipeStat !== false && ($pipeStat['mode'] & 0170000) === 0140000);
        $result = (require __DIR__ . '/auth01-browser-effects.php')(Container::getInstance(), $database);
        $encoded = json_encode($result, JSON_THROW_ON_ERROR);
        auth01Require(fwrite($pipe, $encoded) === mb_strlen($encoded, '8bit'));
        fclose($pipe);

        exit(0);
    }
    if ($replacement) {
        $pipe = fopen('php://fd/3', 'wb');
        $pipeStat = $pipe === false ? false : fstat($pipe);
        auth01Require($pipe !== false && $pipeStat !== false && ($pipeStat['mode'] & 0170000) === 0140000);
        $result = (require __DIR__ . '/auth01-browser-replacement.php')(Container::getInstance(), $database);
        $encoded = json_encode($result, JSON_THROW_ON_ERROR);
        auth01Require(fwrite($pipe, $encoded) === mb_strlen($encoded, '8bit'));
        fclose($pipe);

        exit(0);
    }
    if ($accountOperation !== null) {
        $pipe = fopen('php://fd/3', 'wb');
        $pipeStat = $pipe === false ? false : fstat($pipe);
        auth01Require($pipe !== false && $pipeStat !== false && ($pipeStat['mode'] & 0170000) === 0140000);
        $states = (require __DIR__ . '/auth01-browser-account-state.php')(Container::getInstance(), $database, $accountOperation);
        $encoded = json_encode($states, JSON_THROW_ON_ERROR);
        auth01Require(fwrite($pipe, $encoded) === mb_strlen($encoded, '8bit'));
        fclose($pipe);

        exit(0);
    }
    if ($provision) {
        clearstatcache(true, $database);
        $stat = lstat($database);
        auth01Require($stat !== false && is_file($database) && ! is_link($database) && realpath($database) === $database);
        auth01Require($stat['size'] === 0 && $stat['nlink'] === 1 && $stat['uid'] === posix_geteuid() && ($stat['mode'] & 0077) === 0);
        auth01Require((string) $stat['dev'] === getenv('AUTH01_DB_DEV') && (string) $stat['ino'] === getenv('AUTH01_DB_INO'));
        $pipe = fopen('php://fd/3', 'wb');
        $pipeStat = $pipe === false ? false : fstat($pipe);
        // Node's inherited stdio pipe is a Unix-domain socket on Linux.
        auth01Require($pipe !== false && $pipeStat !== false && ($pipeStat['mode'] & 0170000) === 0140000);
        $app = Container::getInstance();
        $app->instance('log', new NullLogger);
        $db = $app->make('db');
        auth01RequireConnections($db, []);
        $console = $app->make(ConsoleKernel::class);
        $output = new BufferedOutput;
        auth01Require($console->call('migrate', ['--database' => 'sqlite', '--force' => true, '--no-interaction' => true], $output) === 0);
        auth01RequireConnections($db, ['sqlite']);
        Role::create(['name' => RolesEnum::SALESMAN->value, 'guard_name' => 'web']);
        $db->purge('sqlite');
        $fixtures = (require __DIR__ . '/auth01-browser-provision.php')($app, $database);
        $encoded = json_encode($fixtures, JSON_THROW_ON_ERROR);
        auth01Require(fwrite($pipe, $encoded) === mb_strlen($encoded, '8bit'));
        fclose($pipe);

        $challenge = getenv('AUTH01_CHALLENGE');
        auth01Require(is_string($challenge) && preg_match('/^[a-f0-9]{64}$/D', $challenge) === 1);
        $ids = [$fixtures['affected']['id'], $fixtures['unchanged']['id']];
        auth01Require(is_int($ids[0]) && is_int($ids[1]) && $ids[0] > 0 && $ids[1] > 0 && $ids[0] !== $ids[1]);
        $payload = json_encode(['dev' => (string) $stat['dev'], 'ino' => (string) $stat['ino'], 'ids' => $ids], JSON_THROW_ON_ERROR);
        $marker = fopen($scratch . '/provisioned', 'x');
        auth01Require($marker !== false && chmod($scratch . '/provisioned', 0600));
        $proof = hash_hmac('sha256', $payload, $challenge) . "\n" . $payload;
        auth01Require(fwrite($marker, $proof) === mb_strlen($proof, '8bit') && fflush($marker));
        fclose($marker);

        exit(0);
    }
    if (($_SERVER['REQUEST_METHOD'] ?? '') === 'GET' && ($_SERVER['REQUEST_URI'] ?? '') === '/__auth01_readiness') {
        http_response_code(204);

        return;
    }

    auth01Require(is_string($challenge));
    $allowed = [
        'GET /login' => 'login',
        'POST /login' => 'login.store',
        'GET /home' => 'home',
        'GET /api/user' => null,
        'POST /logout' => 'logout',
    ];
    $method = $_SERVER['REQUEST_METHOD'] ?? '';
    $uri = $_SERVER['REQUEST_URI'] ?? '';
    auth01Require(is_string($method) && is_string($uri));
    $asset = $method === 'GET' && preg_match('#^/build/assets/[A-Za-z0-9._/-]+[.](js|css|woff2?|ttf|png|jpe?g|webp|gif|svg)$#D', $uri) === 1 && ! str_contains($uri, '..');
    auth01Require($asset || array_key_exists($method . ' ' . $uri, $allowed));
    auth01Require(! isset($_SERVER['HTTP_X_HTTP_METHOD_OVERRIDE']) && ! isset($_POST['_method']));

    $markerPath = $scratch . '/provisioned';
    clearstatcache(true, $markerPath);
    $markerStat = lstat($markerPath);
    auth01Require($markerStat !== false && is_file($markerPath) && ! is_link($markerPath) && realpath($markerPath) === $markerPath);
    auth01Require($markerStat['uid'] === posix_geteuid() && $markerStat['nlink'] === 1 && ($markerStat['mode'] & 0077) === 0 && $markerStat['size'] <= 1024);
    $proof = file_get_contents($markerPath);
    auth01Require(is_string($proof));
    $parts = explode("\n", $proof, 2);
    auth01Require(count($parts) === 2 && hash_equals(hash_hmac('sha256', $parts[1], $challenge), $parts[0]));
    $marker = json_decode($parts[1], true, 4, JSON_THROW_ON_ERROR);
    auth01Require(is_array($marker) && ($marker['dev'] ?? null) === (string) $stat['dev'] && ($marker['ino'] ?? null) === (string) $stat['ino']);
    $ids = $marker['ids'] ?? null;
    auth01Require(is_array($ids) && count($ids) === 2 && is_int($ids[0] ?? null) && is_int($ids[1] ?? null) && $ids[0] > 0 && $ids[1] > 0 && $ids[0] !== $ids[1]);

    $app = Container::getInstance();
    $db = $app->make('db');
    auth01RequireConnections($db, []);
    clearstatcache(true, $database);
    $current = lstat($database);
    auth01Require($current !== false && is_file($database) && ! is_link($database) && realpath($database) === $database);
    auth01Require($current['dev'] === $stat['dev'] && $current['ino'] === $stat['ino'] && $current['nlink'] === 1 && $current['uid'] === posix_geteuid() && ($current['mode'] & 0077) === 0);
    auth01Require($db->connection('sqlite')->getSchemaBuilder()->hasColumns('users', ['id', 'username', 'password', 'status', 'deleted_at', 'admin_password_generation']));
    auth01Require($db->connection('sqlite')->table('users')->whereIn('id', $ids)->count() === 2);

    if ($asset) {
        $file = $scratch . '/public' . $uri;
        clearstatcache(true, $file);
        $assetStat = lstat($file);
        auth01Require($assetStat !== false && is_file($file) && ! is_link($file) && realpath($file) === $file);
        auth01Require($assetStat['uid'] === posix_geteuid() && $assetStat['nlink'] === 1);
        $types = [
            'js' => 'text/javascript', 'css' => 'text/css', 'woff' => 'font/woff', 'woff2' => 'font/woff2',
            'ttf' => 'font/ttf', 'png' => 'image/png', 'jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg',
            'webp' => 'image/webp', 'gif' => 'image/gif', 'svg' => 'image/svg+xml',
        ];
        $extension = pathinfo($file, PATHINFO_EXTENSION);
        auth01Require(isset($types[$extension]));
        header('Content-Type: ' . $types[$extension]);
        header('X-Content-Type-Options: nosniff');
        auth01Require(readfile($file) !== false);

        return;
    }

    $request = Request::capture();
    auth01Require($request->getMethod() === $method && $request->getPathInfo() === $uri);
    $router = $app->make('router');
    $route = auth01RequireRoute($router->getRoutes()->match($request));
    auth01Require($route->getName() === $allowed[$method . ' ' . $uri]);
    auth01Require('/' . $route->uri() === $uri && in_array($method, $route->methods(), true));
    $stack = $router->gatherRouteMiddleware($route);
    if ($uri === '/api/user') {
        auth01Require(! $request->headers->has('Authorization'));
        auth01SessionIdentityOrder($app, $router, $route);
    } else {
        $session = array_search(StartSession::class, $stack, true);
        $csrf = array_search(PreventRequestForgery::class, $stack, true);
        auth01Require($session !== false && $csrf !== false && $session < $csrf);
        if ($uri === '/home') {
            auth01RouteOrder($router, $route, false, true);
        } elseif ($uri === '/logout') {
            auth01Require(in_array(Authenticate::class, $stack, true));
        } else {
            auth01Require(in_array(RedirectIfAuthenticated::class, $stack, true));
        }
    }
    $response = $kernel->handle($request);
    $response->headers->remove('X-Auth01-Channel');
    if ($method === 'GET' && $uri === '/home' && $response->getStatusCode() === 200 && $request->route()?->getName() === 'home') {
        $guard = $app->make('auth')->guard('web');
        if ($guard instanceof SessionGuard && $guard->check() && $request->user() === $guard->user() && $guard->viaRemember()) {
            $response->headers->set('X-Auth01-Channel', 'remembered');
        }
    }
    $response->send();
    $kernel->terminate($request, $response);
} catch (Throwable) {
    if (PHP_SAPI === 'cli') {
        exit(1);
    }
    http_response_code(503);
}
