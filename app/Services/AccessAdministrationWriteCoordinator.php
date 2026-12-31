<?php

declare(strict_types=1);

namespace App\Services;

use Closure;
use Illuminate\Support\Facades\DB;
use LogicException;
use PDO;
use PDOException;
use RuntimeException;
use Spatie\Permission\Models\Role;
use Symfony\Component\HttpKernel\Exception\ServiceUnavailableHttpException;

final class AccessAdministrationWriteCoordinator
{
    /**
     * Coordinate only writes that affect audited role or membership state.
     *
     * @template T
     *
     * @param  Closure(): T  $operation
     * @return T
     */
    public function transaction(Closure $operation, bool $coordinatesMembership = true): mixed
    {
        $connection = DB::connection();
        if (! $coordinatesMembership) {
            return $connection->transaction($operation);
        }

        if ($connection->getDriverName() === 'sqlite') {
            return $connection->transaction(function () use ($connection, $operation): mixed {
                // Reserve SQLite's writer before reading the audit snapshot without touching any row.
                $connection->table((new Role)->getTable())->whereRaw('1 = 0')->update(['id' => $connection->raw('id')]);

                return $operation();
            });
        }

        if (! in_array($connection->getDriverName(), ['mysql', 'mariadb'], true)) {
            throw new LogicException('Unsupported database for coordinated access administration.');
        }
        if ($connection->transactionLevel() !== 0) {
            throw new LogicException('Acquire the access administration lock before starting the transaction.');
        }

        // A database-specific name separates independent application databases on the same server.
        $lock = 'sales:access-audit:' . mb_substr(hash('sha256', $connection->getDatabaseName()), 0, 40);
        $writer = $connection->getPdo();
        if ($this->lockResult($writer, 'SELECT GET_LOCK(?, 15)', $lock) !== 1) {
            throw new ServiceUnavailableHttpException(1, 'Access administration is busy; retry shortly.');
        }

        try {
            return $connection->transaction(function () use ($connection, $operation, $writer): mixed {
                if ($connection->getPdo() !== $writer) {
                    throw new RuntimeException('The access administration lock connection changed.');
                }

                return $operation();
            });
        } finally {
            // Release on the original write session even if beginning the transaction reconnected.
            try {
                if ($this->lockResult($writer, 'SELECT RELEASE_LOCK(?)', $lock) !== 1) {
                    $connection->disconnect();
                }
            } catch (PDOException) {
                $connection->disconnect();
            }
        }
    }

    private function lockResult(PDO $connection, string $sql, string $lock): int
    {
        $statement = $connection->prepare($sql);
        if ($statement === false || ! $statement->execute([$lock])) {
            return 0;
        }

        return (int) $statement->fetchColumn();
    }
}
