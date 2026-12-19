<?php

declare(strict_types=1);

use App\Http\Middleware\Authenticate;
use App\Http\Middleware\EnsureAccountAccess;
use App\Http\Middleware\HandleInertiaRequests;
use App\Models\User;
use App\Services\AccountAccessService;
use App\Services\UserService;
use Illuminate\Container\Container;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Application;
use Illuminate\Routing\Route;
use Illuminate\Support\Facades\Facade;

/*
 * Fixture preparation only. The future harness owns bootstrap and must verify
 * the protected pipelines; this helper independently checks them again.
 */
return static function (Application $app, string $database, string $operation): array {
    $require = static function (bool $condition): void {
        if (! $condition) {
            throw new RuntimeException('AUTH-01 account fixture prerequisites unavailable.');
        }
    };

    $require(in_array($operation, ['observe', 'inactive', 'archived'], true));
    $require(function_exists('posix_geteuid') && $app->hasBeenBootstrapped());
    $require(Container::getInstance() === $app && Facade::getFacadeApplication() === $app);
    $require($app->environment('testing') && ! $app->configurationIsCached());
    $config = $app->make('config');
    $require($config->get('app.env') === 'testing');
    $require($config->get('database.default') === 'sqlite');
    $require($config->get('database.connections.sqlite.driver') === 'sqlite');
    $require(in_array($config->get('database.connections.sqlite.url'), [null, ''], true));
    $require($config->get('database.connections.sqlite.read') === null && $config->get('database.connections.sqlite.write') === null);
    $require($config->get('database.connections.sqlite.database') === $database);
    $require(in_array($config->get('activitylog.database_connection'), [null, 'sqlite'], true));
    $scratch = dirname($database);
    $require($scratch === getenv('AUTH01_SCRATCH') && $database === $scratch . '/isolated.sqlite');
    auth01ValidateScratch($scratch);
    $fileStat = lstat($database);
    if (! ($fileStat !== false && is_file($database) && ! is_link($database) && realpath($database) === $database)) {
        throw new RuntimeException('AUTH-01 account fixture prerequisites unavailable.');
    }
    $require($fileStat['uid'] === posix_geteuid() && $fileStat['nlink'] === 1 && ($fileStat['mode'] & 0077) === 0);
    $require((string) $fileStat['dev'] === getenv('AUTH01_DB_DEV') && (string) $fileStat['ino'] === getenv('AUTH01_DB_INO'));

    $challenge = getenv('AUTH01_CHALLENGE');
    if (! (is_string($challenge) && preg_match('/^[a-f0-9]{64}$/D', $challenge) === 1)) {
        throw new RuntimeException('AUTH-01 account fixture prerequisites unavailable.');
    }
    $markerPath = $scratch . '/provisioned';
    $markerStat = lstat($markerPath);
    if (! ($markerStat !== false && is_file($markerPath) && ! is_link($markerPath) && realpath($markerPath) === $markerPath)) {
        throw new RuntimeException('AUTH-01 account fixture prerequisites unavailable.');
    }
    $require($markerStat['uid'] === posix_geteuid() && $markerStat['nlink'] === 1 && ($markerStat['mode'] & 0077) === 0 && $markerStat['size'] <= 1024);
    $proof = file_get_contents($markerPath);
    if (! is_string($proof)) {
        throw new RuntimeException('AUTH-01 account fixture prerequisites unavailable.');
    }
    $parts = explode("\n", $proof, 2);
    $require(count($parts) === 2 && hash_equals(hash_hmac('sha256', $parts[1], $challenge), $parts[0]));
    $marker = json_decode($parts[1], true, 4, JSON_THROW_ON_ERROR);
    $require(is_array($marker) && ($marker['dev'] ?? null) === (string) $fileStat['dev'] && ($marker['ino'] ?? null) === (string) $fileStat['ino']);
    $ids = $marker['ids'] ?? null;
    $require(is_array($ids) && count($ids) === 2 && is_int($ids[0] ?? null) && is_int($ids[1] ?? null) && $ids[0] > 0 && $ids[1] > 0 && $ids[0] !== $ids[1]);

    $require(class_exists(EnsureAccountAccess::class) && class_exists(AccountAccessService::class));
    $router = $app->make('router');
    $require(($router->getMiddleware()['account.access'] ?? null) === EnsureAccountAccess::class);
    $home = $router->getRoutes()->getByName('home');
    $versioned = $router->getRoutes()->getByName('api.v1.users');
    $identity = null;
    foreach ($router->getRoutes()->getRoutes() as $route) {
        if ($route->uri() === 'api/user' && in_array('GET', $route->methods(), true)) {
            $identity = $route;
            break;
        }
    }
    foreach ([[$home, false, true], [$versioned, true, false], [$identity, true, false]] as [$route, $sanctum, $inertia]) {
        if (! $route instanceof Route) {
            throw new RuntimeException('AUTH-01 account fixture prerequisites unavailable.');
        }
        $stack = $router->gatherRouteMiddleware($route);
        $authenticated = array_search(Authenticate::class . ($sanctum ? ':sanctum' : ''), $stack, true);
        $access = array_search(EnsureAccountAccess::class, $stack, true);
        $require($authenticated !== false && $access !== false && $authenticated < $access);
        if ($inertia) {
            $shared = array_search(HandleInertiaRequests::class, $stack, true);
            $require($shared !== false && $access < $shared);
        }
    }

    $db = $app->make('db');
    $require(Model::getConnectionResolver() === $db && $db->getConnections() === []);

    return $db->transaction(static function () use ($ids, $operation, $require, $app): array {
        $users = User::withTrashed()->whereKey($ids)->get(['id', 'status', 'deleted_at'])->keyBy('id');
        $affected = $users->get($ids[0]);
        $unchanged = $users->get($ids[1]);
        if (! ($users->count() === 2 && $affected instanceof User && $unchanged instanceof User)) {
            throw new RuntimeException('AUTH-01 account fixture prerequisites unavailable.');
        }
        $require($unchanged->status === 'active' && ! $unchanged->trashed());
        if ($operation !== 'observe') {
            $require($affected->status === 'active' && ! $affected->trashed());
            $service = auth01RequireUserService($app->make(UserService::class), 'AUTH-01 account fixture prerequisites unavailable.');
            if ($operation === 'inactive') {
                $service->updateStatus($affected, 'inactive');
            } else {
                $service->delete($affected);
            }
            $affected->refresh();
        }

        return [
            'affected' => ['active' => $affected->status === 'active', 'archived' => $affected->trashed()],
            'unchanged' => ['active' => $unchanged->status === 'active', 'archived' => $unchanged->trashed()],
        ];
    });
};
