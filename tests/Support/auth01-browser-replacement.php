<?php

declare(strict_types=1);

use App\Models\User;
use App\Services\UserService;
use Illuminate\Foundation\Application;
use Illuminate\Support\Facades\Hash;

/*
 * Service-level fixture preparation only; this does not exercise an
 * administrative HTTP flow or either AUTH-02 option.
 */
return static function (Application $app, string $database): array {
    $require = static function (bool $condition): void {
        if (! $condition) {
            throw new RuntimeException('AUTH-01 replacement fixture prerequisites unavailable.');
        }
    };

    // The existing helper verifies application, file identity, marker and
    // installed middleware order before it opens its sole SQLite connection.
    $states = (require __DIR__ . '/auth01-browser-account-state.php')($app, $database, 'observe');
    $require($states === [
        'affected' => ['active' => true, 'archived' => false],
        'unchanged' => ['active' => true, 'archived' => false],
    ]);

    clearstatcache(true);
    $stat = lstat($database);
    if (! ($stat !== false && is_file($database) && ! is_link($database) && realpath($database) === $database)) {
        throw new RuntimeException('AUTH-01 replacement fixture prerequisites unavailable.');
    }
    $require($stat['uid'] === posix_geteuid() && $stat['nlink'] === 1 && ($stat['mode'] & 0077) === 0);
    $require((string) $stat['dev'] === getenv('AUTH01_DB_DEV') && (string) $stat['ino'] === getenv('AUTH01_DB_INO'));

    $markerPath = dirname($database) . '/provisioned';
    $markerStat = lstat($markerPath);
    if (! ($markerStat !== false && is_file($markerPath) && ! is_link($markerPath) && realpath($markerPath) === $markerPath)) {
        throw new RuntimeException('AUTH-01 replacement fixture prerequisites unavailable.');
    }
    $require($markerStat['uid'] === posix_geteuid() && $markerStat['nlink'] === 1 && ($markerStat['mode'] & 0077) === 0 && $markerStat['size'] <= 1024);
    $challenge = getenv('AUTH01_CHALLENGE');
    if (! (is_string($challenge) && preg_match('/^[a-f0-9]{64}$/D', $challenge) === 1)) {
        throw new RuntimeException('AUTH-01 replacement fixture prerequisites unavailable.');
    }
    $proof = file_get_contents($markerPath);
    if (! is_string($proof)) {
        throw new RuntimeException('AUTH-01 replacement fixture prerequisites unavailable.');
    }
    $parts = explode("\n", $proof, 2);
    $require(count($parts) === 2 && hash_equals(hash_hmac('sha256', $parts[1], $challenge), $parts[0]));
    $marker = json_decode($parts[1], true, 4, JSON_THROW_ON_ERROR);
    $require(is_array($marker) && ($marker['dev'] ?? null) === (string) $stat['dev'] && ($marker['ino'] ?? null) === (string) $stat['ino']);
    $ids = $marker['ids'] ?? null;
    $require(is_array($ids) && count($ids) === 2 && is_int($ids[0] ?? null) && is_int($ids[1] ?? null) && $ids[0] > 0 && $ids[1] > 0 && $ids[0] !== $ids[1]);

    $db = $app->make('db');
    $require(array_keys($db->getConnections()) === ['sqlite']);
    $connection = $db->connection('sqlite');
    $require($connection->getDriverName() === 'sqlite' && $connection->getDatabaseName() === $database);
    $databases = $connection->select('PRAGMA database_list');
    $require(count($databases) === 1 && ($databases[0]->name ?? null) === 'main' && ($databases[0]->file ?? null) === $database);
    $require($connection->getSchemaBuilder()->hasColumns('users', ['admin_password_generation']));

    try {
        return $connection->transaction(static function () use ($app, $ids, $require): array {
            $users = User::withTrashed()->whereKey($ids)->get([
                'id', 'first_name', 'last_name', 'email', 'username', 'phone', 'status',
                'date_of_birth', 'additional_properties', 'password', 'admin_password_generation', 'deleted_at',
            ])->keyBy('id');
            $affected = $users->get($ids[0]);
            $unchanged = $users->get($ids[1]);
            if (! ($users->count() === 2 && $affected instanceof User && $unchanged instanceof User)) {
                throw new RuntimeException('AUTH-01 replacement fixture prerequisites unavailable.');
            }
            $require($affected->status === 'active' && ! $affected->trashed());
            $require($unchanged->status === 'active' && ! $unchanged->trashed());
            $generation = $affected->getRawOriginal('admin_password_generation');
            $otherGeneration = $unchanged->getRawOriginal('admin_password_generation');
            $otherPassword = $unchanged->getRawOriginal('password');
            $secret = bin2hex(random_bytes(32));

            $service = auth01RequireUserService($app->make(UserService::class), 'AUTH-01 replacement fixture prerequisites unavailable.');
            $service->update($affected, ['password' => $secret]);
            $affected->refresh();
            $unchanged->refresh();

            $result = [
                'generation_changed' => $affected->getRawOriginal('admin_password_generation') !== null
                    && $affected->getRawOriginal('admin_password_generation') !== $generation,
                'current_credential_stored' => Hash::check($secret, $affected->password),
                'other_generation_unchanged' => $unchanged->getRawOriginal('admin_password_generation') === $otherGeneration,
                'other_credential_unchanged' => $unchanged->getRawOriginal('password') === $otherPassword,
            ];
            $require(! in_array(false, $result, true));

            return $result;
        });
    } catch (Throwable) {
        throw new RuntimeException('AUTH-01 replacement fixture preparation unavailable.');
    }
};
