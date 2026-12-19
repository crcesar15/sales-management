<?php

declare(strict_types=1);

use App\Enums\CashMovementType;
use App\Enums\CashRegisterShiftStatus;
use App\Enums\RolesEnum;
use App\Models\CashRegister;
use App\Models\CashRegisterMovement;
use App\Models\CashRegisterShift;
use App\Models\Store;
use App\Models\User;
use Illuminate\Container\Container;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Application;
use Spatie\Permission\Models\Role;

/*
 * The caller owns application bootstrap, schema preparation, control checks,
 * and the lifetime and identity of the private scratch database.
 */
return static function (Application $app, string $database): array {
    $require = static function (bool $condition): void {
        if (! $condition) {
            throw new RuntimeException('AUTH-01 fixture prerequisites unavailable.');
        }
    };

    $require(function_exists('posix_geteuid'));
    $require(Container::getInstance() === $app);
    $config = $app->make('config');
    $require($app->environment('testing') && $config->get('app.env') === 'testing');
    $require($config->get('database.default') === 'sqlite');
    $require($config->get('database.connections.sqlite.driver') === 'sqlite');
    $require(in_array($config->get('database.connections.sqlite.url'), [null, ''], true));
    $require($config->get('database.connections.sqlite.read') === null);
    $require($config->get('database.connections.sqlite.write') === null);
    $require($config->get('database.connections.sqlite.database') === $database);
    $scratch = dirname($database);
    $require($scratch === getenv('AUTH01_SCRATCH') && $database === $scratch . '/isolated.sqlite');
    auth01ValidateScratch($scratch);
    $fileStat = lstat($database);
    if (! ($fileStat !== false && is_file($database) && ! is_link($database) && realpath($database) === $database)) {
        throw new RuntimeException('AUTH-01 fixture prerequisites unavailable.');
    }
    $require($fileStat['uid'] === posix_geteuid() && $fileStat['nlink'] === 1 && ($fileStat['mode'] & 0077) === 0);
    $device = getenv('AUTH01_DB_DEV');
    $inode = getenv('AUTH01_DB_INO');
    $require(is_string($device) && preg_match('/^(0|[1-9][0-9]*)$/D', $device) === 1);
    $require(is_string($inode) && preg_match('/^[1-9][0-9]*$/D', $inode) === 1);
    $require((string) $fileStat['dev'] === $device && (string) $fileStat['ino'] === $inode);
    $configuredStat = stat($config->get('database.connections.sqlite.database'));
    $require($configuredStat !== false && $configuredStat['dev'] === $fileStat['dev'] && $configuredStat['ino'] === $fileStat['ino']);

    // Reject previously resolved connections: their effective PDO target could
    // differ from the current configuration, even if the config now looks safe.
    $db = $app->make('db');
    $require(Model::getConnectionResolver() === $db && $db->getConnections() === []);

    $credentials = [
        'affected' => bin2hex(random_bytes(32)),
        'unchanged' => bin2hex(random_bytes(32)),
    ];

    return $db->transaction(static function () use ($credentials): array {
        $role = Role::query()->where('name', RolesEnum::SALESMAN->value)->where('guard_name', 'web')->first();
        if ($role === null || $role->permissions()->exists()) {
            throw new RuntimeException('AUTH-01 fixture prerequisites unavailable.');
        }

        return User::withoutEvents(static function () use ($credentials, $role): array {
            $fixtures = [];
            foreach ($credentials as $alias => $password) {
                $user = User::factory()->create([
                    'status' => 'active',
                    'password' => $password,
                ]);
                $user->assignRole($role);
                $fixtures[$alias] = [
                    'id' => $user->getKey(),
                    'username' => $user->username,
                    'password' => $password,
                ];
                if ($alias === 'affected') {
                    $store = Store::factory()->create(['status' => 'active']);
                    $register = CashRegister::factory()->create(['store_id' => $store->id]);
                    $user->stores()->attach($store->id);
                    $shift = CashRegisterShift::factory()->create([
                        'cash_register_id' => $register->id,
                        'user_id' => $user->id,
                        'status' => CashRegisterShiftStatus::OPEN->value,
                        'closed_at' => null,
                    ]);
                    CashRegisterMovement::factory()->create([
                        'cash_register_shift_id' => $shift->id,
                        'user_id' => $user->id,
                        'type' => CashMovementType::CASH_IN->value,
                    ]);
                }
            }

            return $fixtures;
        });
    });
};
