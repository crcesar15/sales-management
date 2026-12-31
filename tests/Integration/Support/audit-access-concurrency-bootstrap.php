<?php

declare(strict_types=1);

use Illuminate\Contracts\Console\Kernel as ConsoleKernel;
use Illuminate\Database\Connection;
use Illuminate\Foundation\Bootstrap\HandleExceptions;

function auditConcurrencyDatabase(): Connection
{
    $socket = getenv('DB_SOCKET');
    if (getenv('AUD02_MYSQL_CONCURRENCY') !== '1' || getenv('APP_ENV') !== 'testing'
        || getenv('DB_CONNECTION') !== 'mysql' || getenv('DB_DATABASE') !== 'aud02_disposable'
        || getenv('DATABASE_URL') !== false || getenv('APP_CONFIG_CACHE') !== false
        || ! is_string($socket) || ! preg_match('~\A/var/tmp/aud02-mysql\.[a-zA-Z0-9]+/mysql\.sock\z~', $socket)
        || realpath(dirname($socket)) !== dirname($socket) || filetype($socket) !== 'socket'
        || fileowner(dirname($socket)) !== posix_geteuid() || (fileperms(dirname($socket)) & 0777) !== 0700
        || file_exists('.env') || file_exists('.env.testing') || file_exists('bootstrap/cache/config.php')) {
        throw new RuntimeException('Expected the private, offline AUD-02 MySQL fixture.');
    }
    $app = require 'bootstrap/app.php';
    $previousErrorHandler = get_error_handler();
    $previousExceptionHandler = get_exception_handler();
    try {
        $app->make(ConsoleKernel::class)->bootstrap();
    } finally {
        $errorHandler = get_error_handler();
        if ($errorHandler !== $previousErrorHandler && $errorHandler instanceof Closure
            && (new ReflectionFunction($errorHandler))->getClosureThis() instanceof HandleExceptions) {
            restore_error_handler();
        }
        $exceptionHandler = get_exception_handler();
        if ($exceptionHandler !== $previousExceptionHandler && $exceptionHandler instanceof Closure
            && (new ReflectionFunction($exceptionHandler))->getClosureThis() instanceof HandleExceptions) {
            restore_exception_handler();
        }
    }
    $db = $app['db']->connection();
    if (! $app->environment('testing') || $db->getDriverName() !== 'mysql' || $db->getDatabaseName() !== 'aud02_disposable'
        || $db->getConfig('unix_socket') !== $socket || $db->getConfig('url') !== null) {
        throw new RuntimeException('Effective fixture connection is unsafe.');
    }
    $server = $db->selectOne('SELECT @@skip_networking AS offline, @@datadir AS directory, @@socket AS socket, @@version AS version');
    if ($server === null || (int) $server->offline !== 1 || $server->directory !== dirname($socket) . '/data/'
        || $server->socket !== $socket || ! str_starts_with($server->version, '8.4.')) {
        throw new RuntimeException('Rejected MySQL server identity.');
    }

    return $db;
}
