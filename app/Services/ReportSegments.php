<?php

declare(strict_types=1);

namespace App\Services;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder as EloquentBuilder;
use Illuminate\Database\Query\Builder;

/**
 * @phpstan-type Segment array{start: CarbonImmutable, end: CarbonImmutable, timezone: string}
 * @phpstan-type Era array{start: CarbonImmutable|null, end: CarbonImmutable|null, timezone: string}
 * @phpstan-type SegmentBounds array{start: string, end: string, timezone: string}
 */
final class ReportSegments
{
    /**
     * The window arguments represent civil labels (parsed in UTC without attaching a business zone).
     *
     * @param  list<Era>  $eras
     * @return list<Segment>
     */
    public static function intersect(array $eras, CarbonImmutable $from, CarbonImmutable $until, CarbonImmutable $cutoff): array
    {
        $segments = [];
        foreach ($eras as $era) {
            $start = $from->shiftTimezone($era['timezone']);
            $end = $until->shiftTimezone($era['timezone'])->min($cutoff);
            if ($era['start'] !== null) {
                $start = $start->max($era['start']);
            }
            if ($era['end'] !== null) {
                $end = $end->min($era['end']);
            }
            if ($start->lt($end)) {
                $segments[] = ['start' => $start, 'end' => $end, 'timezone' => $era['timezone']];
            }
        }

        return $segments;
    }

    /**
     * @param  list<Segment>  $segments
     * @return list<SegmentBounds>
     */
    public static function bounds(array $segments): array
    {
        return array_map(static fn (array $segment): array => [
            'start' => self::utcString($segment['start']), 'end' => self::utcString($segment['end']), 'timezone' => $segment['timezone'],
        ], $segments);
    }

    public static function utcString(CarbonImmutable $instant): string
    {
        return $instant->utc()->format('Y-m-d\TH:i:s.u\Z');
    }

    public static function storageDate(CarbonImmutable $instant): string
    {
        // Event columns store whole seconds. Round both sides of each half-open predicate up.
        if ($instant->microsecond !== 0) {
            $instant = $instant->addSecond()->startOfSecond();
        }

        return $instant->setTimezone((string) config('app.timezone', 'UTC'))->format('Y-m-d H:i:s');
    }

    /**
     * @param  EloquentBuilder<*>|Builder  $query
     * @param  list<SegmentBounds>  $bounds
     */
    public static function constrain(EloquentBuilder|Builder $query, string $column, array $bounds): void
    {
        if ($bounds === []) {
            $query->whereRaw('1 = 0');

            return;
        }

        $query->where(function (EloquentBuilder|Builder $ranges) use ($column, $bounds): void {
            foreach ($bounds as $segment) {
                $ranges->orWhere(function (EloquentBuilder|Builder $range) use ($column, $segment): void {
                    $range->where($column, '>=', self::storageDate(CarbonImmutable::parse($segment['start'])))
                        ->where($column, '<', self::storageDate(CarbonImmutable::parse($segment['end'])));
                });
            }
        });
    }
}
