<?php

declare(strict_types=1);

namespace App\Services;

use App\Http\Resources\ActivityLog\ActivityLogProjection;
use App\Support\SortDirectionNormalizer;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Connection;
use Illuminate\Database\Eloquent\Builder;
use PDO;
use Pdo\Sqlite;
use Spatie\Activitylog\Models\Activity;

final class ActivityLogService
{
    /**
     * Whitelist of supported sort keys mapped to database columns.
     *
     * @var array<string, string>
     */
    private const SORT_COLUMN_MAP = [
        'created_at' => 'created_at',
        'event' => 'event',
        'log_name' => 'log_name',
    ];

    /**
     * Paginated, filtered and sorted list of activity logs.
     *
     * @return LengthAwarePaginator<int, Activity>
     */
    public function list(
        ?string $filter = null,
        ?string $event = null,
        string $orderBy = 'created_at',
        string $orderDirection = 'desc',
        int $perPage = 15,
    ): LengthAwarePaginator {
        $sortColumn = self::SORT_COLUMN_MAP[$orderBy] ?? 'created_at';
        $direction = SortDirectionNormalizer::normalize($orderDirection);

        return Activity::query()
            ->with('causer')
            ->when(
                $filter !== null && $filter !== '',
                function (Builder $query) use ($filter): void {
                    $filterValue = '%' . $filter . '%';

                    $query->where(function (Builder $subQuery) use ($filterValue): void {
                        $subQuery->where('log_name', 'like', $filterValue)
                            ->orWhere('subject_type', 'like', $filterValue)
                            ->orWhere('event', 'like', $filterValue);

                        $this->applyTrustedExactDescriptionSearch($subQuery, $filterValue);
                        $this->applyTrustedNumericDescriptionSearch($subQuery, $filterValue);
                    });
                }
            )
            ->when(
                $event !== null && $event !== '',
                fn (Builder $query) => $query->where('event', $event)
            )
            ->orderBy($sortColumn, $direction)
            ->orderBy('id', $direction)
            ->paginate($perPage)
            ->withQueryString();
    }

    /**
     * Match finite trusted descriptions using exact byte-level comparison on MySQL/MariaDB
     * so case/accent/pad-insensitive collations cannot admit untrusted prose.
     *
     * @param  Builder<Activity>  $subQuery
     */
    private function applyTrustedExactDescriptionSearch(Builder $subQuery, string $filterValue): void
    {
        $searchable = ActivityLogProjection::searchableDescriptions();
        $connection = $subQuery->getConnection();
        $driver = $connection instanceof Connection ? $connection->getDriverName() : null;

        $subQuery->orWhere(function (Builder $descriptionQuery) use ($searchable, $driver, $filterValue): void {
            if (in_array($driver, ['mysql', 'mariadb'], true)) {
                $placeholders = implode(', ', array_fill(0, count($searchable), '?'));
                $descriptionQuery->whereRaw("CAST(description AS BINARY) IN ({$placeholders})", $searchable);
            } else {
                $descriptionQuery->whereIn('description', $searchable);
            }

            $descriptionQuery->where('description', 'like', $filterValue);
        });
    }

    /**
     * Search numeric-parameterized trusted descriptions using a driver-aware positive grammar.
     * Unknown drivers fail closed (no hidden-prose matching).
     *
     * @param  Builder<Activity>  $subQuery
     */
    private function applyTrustedNumericDescriptionSearch(Builder $subQuery, string $filterValue): void
    {
        $connection = $subQuery->getConnection();
        if (! $connection instanceof Connection) {
            return;
        }

        $driver = $connection->getDriverName();

        if (in_array($driver, ['mysql', 'mariadb'], true)) {
            $pattern = ActivityLogProjection::trustedNumericDescriptionMysqlRegex();
            $isMariaDb = $this->isMariaDbConnection($connection, $driver);

            $subQuery->orWhere(function (Builder $numericQuery) use ($pattern, $isMariaDb, $filterValue): void {
                if ($isMariaDb) {
                    $numericQuery->whereRaw('CAST(description AS BINARY) REGEXP ?', [$pattern]);
                } else {
                    // MySQL requires a literal match type; keep the description pattern bound.
                    $numericQuery->whereRaw("REGEXP_LIKE(description, ?, 'c')", [$pattern]);
                }

                $numericQuery->where('description', 'like', $filterValue);
            });

            return;
        }

        if ($driver === 'sqlite') {
            $pdo = $connection->getPdo();

            if ($pdo instanceof Sqlite) {
                $pdo->createFunction(
                    'audit_is_trusted_numeric_description',
                    static fn (?string $description): int => is_string($description)
                        && ActivityLogProjection::isTrustedNumericStructuredDescription($description) ? 1 : 0,
                    1,
                );

                $subQuery->orWhere(function (Builder $numericQuery) use ($filterValue): void {
                    $numericQuery
                        ->whereRaw('audit_is_trusted_numeric_description(description) = 1')
                        ->where('description', 'like', $filterValue);
                });
            }
        }
    }

    private function isMariaDbConnection(Connection $connection, string $driver): bool
    {
        if ($driver === 'mariadb') {
            return true;
        }

        $serverVersion = $connection->getPdo()->getAttribute(PDO::ATTR_SERVER_VERSION);

        return is_string($serverVersion) && mb_stripos($serverVersion, 'mariadb') !== false;
    }
}
