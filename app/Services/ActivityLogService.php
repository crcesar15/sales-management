<?php

declare(strict_types=1);

namespace App\Services;

use App\Http\Resources\ActivityLog\ActivityLogProjection;
use App\Support\SortDirectionNormalizer;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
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
                            ->orWhere('event', 'like', $filterValue)
                            ->orWhere(function (Builder $descriptionQuery) use ($filterValue): void {
                                $descriptionQuery
                                    ->whereIn('description', ActivityLogProjection::SAFE_DESCRIPTIONS)
                                    ->where('description', 'like', $filterValue);
                            });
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
}
