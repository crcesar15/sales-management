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

    public static function storageDate(CarbonImmutable $instant, bool $withMicroseconds = false): string
    {
        // Round both bounds up only for columns that store whole seconds.
        if (! $withMicroseconds && $instant->microsecond !== 0) {
            $instant = $instant->addSecond()->startOfSecond();
        }

        // SQLite compares text and legacy receipts may omit the zero fractional part.
        $format = $instant->microsecond === 0 ? 'Y-m-d H:i:s' : 'Y-m-d H:i:s.u';

        return $instant->setTimezone((string) config('app.timezone', 'UTC'))->format($format);
    }

    /**
     * @param  EloquentBuilder<*>|Builder  $query
     * @param  list<SegmentBounds>  $bounds
     */
    public static function constrain(EloquentBuilder|Builder $query, string $column, array $bounds, bool $withMicroseconds = false): void
    {
        if ($bounds === []) {
            $query->whereRaw('1 = 0');

            return;
        }

        $query->where(function (EloquentBuilder|Builder $ranges) use ($column, $bounds, $withMicroseconds): void {
            foreach ($bounds as $segment) {
                $ranges->orWhere(function (EloquentBuilder|Builder $range) use ($column, $segment, $withMicroseconds): void {
                    $range->where($column, '>=', self::storageDate(CarbonImmutable::parse($segment['start']), $withMicroseconds))
                        ->where($column, '<', self::storageDate(CarbonImmutable::parse($segment['end']), $withMicroseconds));
                });
            }
        });
    }
}
