<?php

declare(strict_types=1);

namespace App\Services;

use Closure;
use Illuminate\Contracts\Events\Dispatcher;
use Illuminate\Database\Connection;
use Illuminate\Database\DatabaseManager;
use Illuminate\Database\Migrations\DatabaseMigrationRepository;
use Illuminate\Database\Migrations\Migrator;
use Illuminate\Filesystem\Filesystem;
use Illuminate\Support\Facades\DB;
use RuntimeException;

final class CatalogIdentityActivationService
{
    public function __construct(
        private readonly CatalogIdentityHealthService $health,
        private readonly DatabaseManager $database,
        private readonly Filesystem $files,
        private readonly Dispatcher $events,
    ) {}

    /** @return array{bool, array<string, int>} */
    public function activate(string $readerName): array
    {
        [$schema, $socket] = $this->eligible($readerName);
        $writer = DB::connection('mysql');
        $reader = DB::connection($readerName);
        $fence = new CatalogIdentityWriterFence($writer, $reader, $schema, $socket);
        $restoreWriter = $this->inhibitReconnect($writer);
        $restoreReader = $this->inhibitReconnect($reader);
        try {
            $fence->begin();
            $counts = $this->health->scan($reader);
            if ($this->health->blocked($counts)) {
                return [false, $counts];
            }
            $fence->checkpoint('handoff');
            $previous = getenv('CATALOG_IDENTITY_WRITERS_FENCED');
            if ($previous !== false) {
                throw new RuntimeException('ambient flag');
            }
            putenv('CATALOG_IDENTITY_WRITERS_FENCED=1');
            try {
                $repository = new DatabaseMigrationRepository($this->database, 'migrations');
                $migrator = new Migrator($repository, $this->database, $this->files, $this->events);
                $path = base_path('database/migrations/catalog-identity/2026_12_04_120100_enforce_catalog_identity_keys.php');
                $migrator->usingConnection('mysql', function () use ($migrator, $writer, $path): void {
                    if ($migrator->resolveConnection('mysql') !== $writer || $this->database->connection() !== $writer) {
                        throw new RuntimeException('migration connection');
                    }
                    if ($migrator->run([$path]) !== [$path]) {
                        throw new RuntimeException('migration checkpoint');
                    }
                });
            } finally {
                putenv('CATALOG_IDENTITY_WRITERS_FENCED');
            }
            $fence->checkpoint('verification');
            $after = $this->health->scan($reader, true);
            if ($this->health->blocked($after)) {
                throw new RuntimeException('verification');
            }
            $fence->checkpoint('verified');

            return [true, $counts];
        } finally {
            $fence->close();
            $restoreWriter();
            $restoreReader();
        }
    }

    /** @return array{string, string} */
    private function eligible(string $readerName): array
    {
        $socket = getenv('DB_SOCKET');
        $schema = getenv('DB_DATABASE');
        $profiles = [
            'cat01_guard_trial' => ['CAT01_MYSQL_ACTIVATION', 'guard'],
            'cat01_fence_trial' => ['CAT01_MYSQL_FENCE', 'fence'],
        ];
        if (! is_string($schema) || ! isset($profiles[$schema]) || ! is_string($socket)
            || getenv($profiles[$schema][0]) !== '1' || getenv('APP_ENV') !== 'testing'
            || getenv('DB_CONNECTION') !== 'mysql' || getenv('DATABASE_URL') !== false
            || getenv('APP_CONFIG_CACHE') !== false || getenv('CATALOG_IDENTITY_WRITERS_FENCED') !== false
            || getenv('SESSION_DRIVER') !== 'array' || getenv('CACHE_DRIVER') !== 'array' || getenv('QUEUE_CONNECTION') !== 'sync'
            || $readerName !== 'catalog_preflight'
            || preg_match('~^/tmp/opencode/cat01-mysql-' . $profiles[$schema][1] . '\.[A-Za-z0-9]+/mysql\.sock$~D', $socket) !== 1) {
            throw new RuntimeException('profile');
        }
        $dir = dirname($socket);
        if (! function_exists('posix_geteuid') || ! is_dir($dir) || is_link($dir) || realpath($dir) !== $dir
            || fileowner($dir) !== posix_geteuid() || (fileperms($dir) & 0077) !== 0
            || ! is_dir($dir . '/data') || is_link($dir . '/data') || realpath($dir . '/data') !== $dir . '/data'
            || fileowner($dir . '/data') !== posix_geteuid() || (fileperms($dir . '/data') & 0077) !== 0
            || ! file_exists($socket) || is_link($socket) || filetype($socket) !== 'socket'
            || file_exists(base_path('.env')) || file_exists(base_path('.env.testing'))
            || app()->configurationIsCached() || ! app()->environment('testing')) {
            throw new RuntimeException('profile');
        }
        $writer = config('database.connections.mysql');
        $reader = config('database.connections.' . $readerName);
        if (config('database.default') !== 'mysql' || config('session.driver') !== 'array' || config('cache.default') !== 'array'
            || config('queue.default') !== 'sync' || ! is_array($writer) || ! is_array($reader)) {
            throw new RuntimeException('profile');
        }
        foreach ([$writer, $reader] as $config) {
            if (($config['driver'] ?? null) !== 'mysql' || ($config['unix_socket'] ?? null) !== $socket
                || ($config['database'] ?? null) !== $schema || ($config['url'] ?? null) !== null
                || isset($config['read']) || isset($config['write'])) {
                throw new RuntimeException('profile');
            }
        }
        if (($writer['username'] ?? null) !== 'cat01_guard_activator' || ($reader['username'] ?? null) !== 'cat01_guard_reader') {
            throw new RuntimeException('profile');
        }

        return [$schema, $socket];
    }

    private function inhibitReconnect(Connection $connection): Closure
    {
        $get = Closure::bind(static fn (Connection $target) => $target->reconnector, null, Connection::class);
        $original = $get($connection);
        $connection->setReconnector(static function (): never {
            throw new RuntimeException('connection interrupted');
        });

        return static function () use ($connection, $original): void {
            $restore = Closure::bind(static function (Connection $target, mixed $callback): void {
                $target->reconnector = $callback;
            }, null, Connection::class);
            $restore($connection, $original);
        };
    }
}
