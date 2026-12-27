<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\SalesOrder;
use App\Models\User;
use Spatie\Activitylog\Models\Activity;

final class SaleActionHistoryService
{
    /**
     * Project the existing manual activity for a sale the caller has authorized.
     *
     * @return list<array{action: 'edited'|'validated'|'reopened', actor_name: ?string, recorded_at: string}>
     */
    public function forAuthorizedSale(SalesOrder $sale): array
    {
        $actions = [
            "Order {$sale->id} updated" => 'edited',
            "Order {$sale->id} validated" => 'validated',
            "Order {$sale->id} reopened for editing" => 'reopened',
        ];
        $saleType = $sale->getMorphClass();
        $userType = (new User)->getMorphClass();

        $activities = Activity::query()
            ->where('subject_type', $saleType)
            ->where('subject_id', $sale->id)
            ->where('log_name', 'sales_order')
            ->whereNull('event') // Automatic model logs have an event name.
            ->whereIn('description', array_keys($actions))
            ->latest('created_at')
            ->latest('id')
            ->get(['subject_type', 'log_name', 'description', 'causer_type', 'causer_id', 'created_at'])
            // SQL collations can match non-identical text.
            ->filter(fn (Activity $activity): bool => $activity->subject_type === $saleType
                && $activity->log_name === 'sales_order'
                && isset($actions[$activity->description]));

        $actorIds = $activities->whereStrict('causer_type', $userType)->pluck('causer_id')->filter()->unique()->all();
        $actors = User::withTrashed()->whereKey($actorIds)->get(['id', 'first_name', 'last_name'])->keyBy('id');

        $history = [];
        foreach ($activities as $activity) {
            $recordedAt = $activity->created_at?->toISOString();
            if ($recordedAt === null) {
                continue;
            }

            $actor = $activity->causer_type === $userType && $activity->causer_id !== null
                ? $actors->get($activity->causer_id)
                : null;
            $history[] = [
                'action' => $actions[$activity->description],
                'actor_name' => $actor === null ? null : (mb_trim($actor->full_name) ?: null),
                'recorded_at' => $recordedAt,
            ];
        }

        return $history;
    }
}
