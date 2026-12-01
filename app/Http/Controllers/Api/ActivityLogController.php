<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Enums\PermissionsEnum;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\ActivityLogs\ListActivityLogRequest;
use App\Http\Resources\ActivityLog\ActivityLogResource;
use App\Services\ActivityLogService;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

final class ActivityLogController extends Controller
{
    public function __construct(private readonly ActivityLogService $activityLogService) {}

    public function index(ListActivityLogRequest $request): AnonymousResourceCollection
    {
        $this->authorize(PermissionsEnum::ACTIVITY_LOGS_VIEW->value, auth()->user());

        $validated = $request->validated();

        $activities = $this->activityLogService->list(
            filter: isset($validated['filter']) && $validated['filter'] !== '' ? (string) $validated['filter'] : null,
            event: isset($validated['event']) && $validated['event'] !== '' ? (string) $validated['event'] : null,
            orderBy: (string) ($validated['order_by'] ?? 'created_at'),
            orderDirection: (string) ($validated['order_direction'] ?? 'desc'),
            perPage: (int) ($validated['per_page'] ?? 15),
        );

        return ActivityLogResource::collection($activities);
    }
}
