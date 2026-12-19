<?php

declare(strict_types=1);

use App\Enums\CashRegisterShiftStatus;
use App\Models\CashRegisterShift;
use App\Models\User;
use Illuminate\Foundation\Application;

/*
 * Internal snapshot for the private harness. Only keyed digests and boolean
 * invariants leave this function; the lease compares them with its baseline.
 */
return static function (Application $app, string $database): array {
    $require = static function (bool $condition): void {
        if (! $condition) {
            throw new RuntimeException('AUTH-01 effect observation unavailable.');
        }
    };

    // This checks the initialized app, isolated file, authenticated marker and
    // protected middleware ordering before opening the SQLite connection.
    (require __DIR__ . '/auth01-browser-account-state.php')($app, $database, 'observe');
    clearstatcache(true);
    $stat = lstat($database);
    if (! ($stat !== false && is_file($database) && ! is_link($database) && realpath($database) === $database)) {
        throw new RuntimeException('AUTH-01 effect observation unavailable.');
    }
    $require($stat['uid'] === posix_geteuid() && $stat['nlink'] === 1 && ($stat['mode'] & 0077) === 0);
    $require((string) $stat['dev'] === getenv('AUTH01_DB_DEV') && (string) $stat['ino'] === getenv('AUTH01_DB_INO'));
    $challenge = getenv('AUTH01_CHALLENGE');
    if (! (is_string($challenge) && preg_match('/^[a-f0-9]{64}$/D', $challenge) === 1)) {
        throw new RuntimeException('AUTH-01 effect observation unavailable.');
    }
    $markerPath = dirname($database) . '/provisioned';
    $markerStat = lstat($markerPath);
    if (! ($markerStat !== false && is_file($markerPath) && ! is_link($markerPath) && realpath($markerPath) === $markerPath)) {
        throw new RuntimeException('AUTH-01 effect observation unavailable.');
    }
    $require($markerStat['uid'] === posix_geteuid() && $markerStat['nlink'] === 1 && ($markerStat['mode'] & 0077) === 0 && $markerStat['size'] <= 1024);
    $proof = file_get_contents($markerPath);
    if (! is_string($proof)) {
        throw new RuntimeException('AUTH-01 effect observation unavailable.');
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

    return $connection->transaction(static function () use ($ids, $challenge, $require): array {
        $user = User::withTrashed()->whereKey($ids[0])->first(['id', 'locale', 'theme']);
        if (! $user instanceof User) {
            throw new RuntimeException('AUTH-01 effect observation unavailable.');
        }
        $shifts = CashRegisterShift::query()->where('user_id', $ids[0])->get();
        $require($shifts->count() === 1);
        $shift = $shifts->sole();
        $movements = $shift->movements()->orderBy('id')->get()->map(fn ($row) => $row->getRawOriginal())->all();
        $sales = $shift->salesOrders()->orderBy('id')->get()->map(fn ($row) => $row->getRawOriginal())->all();
        $payments = $shift->salesOrderPayments()->orderBy('id')->get()->map(fn ($row) => $row->getRawOriginal())->all();
        $digest = static fn (mixed $value): string => hash_hmac('sha256', json_encode($value, JSON_THROW_ON_ERROR), $challenge);

        return [
            'shift_open' => $shift->status === CashRegisterShiftStatus::OPEN && $shift->closed_at === null,
            'assigned_cashier' => $shift->user_id === $ids[0],
            'history_present' => count($movements) > 0,
            'shift_digest' => $digest($shift->getRawOriginal()),
            'history_digest' => $digest([$movements, $sales, $payments]),
            'preferences_digest' => $digest([$user->getRawOriginal('locale'), $user->getRawOriginal('theme')]),
        ];
    });
};
