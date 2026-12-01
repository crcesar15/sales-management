<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Enums\PermissionsEnum;
use App\Http\Requests\ActivityLogs\ListActivityLogRequest;
use App\Http\Resources\ActivityLog\ActivityLogCollection;
use App\Services\ActivityLogService;
use Inertia\Inertia;
use Inertia\Response as InertiaResponse;

final class ActivityLogController extends Controller
{
    public function __construct(private readonly ActivityLogService $activityLogService) {}

    public function index(ListActivityLogRequest $request): InertiaResponse
    {
        $this->authorize(PermissionsEnum::ACTIVITY_LOGS_VIEW);

        $validated = $request->validated();

        $filter = isset($validated['filter']) && $validated['filter'] !== '' ? (string) $validated['filter'] : null;
        $event = isset($validated['event']) && $validated['event'] !== '' ? (string) $validated['event'] : null;
        $orderBy = (string) ($validated['order_by'] ?? 'created_at');
        $orderDirection = (string) ($validated['order_direction'] ?? 'desc');
        $perPage = (int) ($validated['per_page'] ?? 15);

        $activities = $this->activityLogService->list(
            filter: $filter,
            event: $event,
            orderBy: $orderBy,
            orderDirection: $orderDirection,
            perPage: $perPage,
        );

        return Inertia::render('ActivityLogs/Index', [
            'activityLogs' => new ActivityLogCollection($activities),
            'filters' => [
                'filter' => $filter,
                'event' => $event,
                'order_by' => $orderBy,
                'order_direction' => $orderDirection,
                'per_page' => $perPage,
            ],
        ]);
    }
}
