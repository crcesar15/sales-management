<?php

declare(strict_types=1);

namespace App\Services;

use Carbon\CarbonImmutable;
use Illuminate\Validation\ValidationException;

/**
 * @phpstan-import-type Era from ReportSegments
 * @phpstan-import-type Segment from ReportSegments
 *
 * @phpstan-type ReportPeriod array{
 *     start: CarbonImmutable, end: CarbonImmutable, comparison_start: CarbonImmutable|null, comparison_end: CarbonImmutable|null,
 *     now: CarbonImmutable, timezone: string, preset: string, comparison: string, from: string, to: string,
 *     segments: list<Segment>, comparison_segments: list<Segment>, comparison_from: string|null,
 *     elapsed_only: bool, timezone_changed: bool, reference_before: CarbonImmutable
 * }
 */
final class ReportingPeriodService
{
    public function __construct(private readonly BusinessClock $clock) {}

    /**
     * @param  array<string, mixed>  $filters
     * @return ReportPeriod
     */
    public function resolve(array $filters): array
    {
        $cutoff = CarbonImmutable::now('UTC');
        $configuredZone = $this->clock->currentZone();
        $transitions = $this->clock->transitions();
        $zone = $transitions[0]['old_timezone'] ?? $configuredZone;
        $eras = [];
        $prior = null;
        foreach ($transitions as $transition) {
            if ($transition['effective_at']->gt($cutoff)) {
                break;
            }
            $eras[] = ['start' => $prior, 'end' => $transition['effective_at'], 'timezone' => $zone];
            $zone = $transition['new_timezone'];
            $prior = $transition['effective_at'];
        }
        $eras[] = ['start' => $prior, 'end' => null, 'timezone' => $zone];

        // Perform date arithmetic on civil labels, not on the active zone's UTC boundaries.
        $wallNow = $cutoff->setTimezone($zone)->shiftTimezone('UTC');
        $today = $wallNow->startOfDay();
        $preset = (string) ($filters['preset'] ?? 'today');
        $from = match ($preset) {
            'last_7_days' => $today->subDays(6),
            'last_30_days' => $today->subDays(29),
            'month_to_date' => $today->startOfMonth(),
            'custom' => CarbonImmutable::parse((string) $filters['from'], 'UTC')->startOfDay(),
            default => $today,
        };
        $to = $preset === 'custom' ? CarbonImmutable::parse((string) $filters['to'], 'UTC')->startOfDay() : $today;
        if ($preset === 'custom') {
            $this->validateCustom($eras, $from, $to, $today, $cutoff);
        }
        $segments = ReportSegments::intersect($eras, $from, $to->addDay(), $cutoff);
        $last = $segments === [] ? null : $segments[array_key_last($segments)];
        $start = $segments[0]['start'] ?? $from->shiftTimezone($zone);
        $end = $last['end'] ?? $to->addDay()->shiftTimezone($zone)->min($cutoff);

        $comparison = (string) ($filters['comparison'] ?? 'automatic');
        $previous = [];
        $previousFrom = null;
        if ($comparison !== 'off') {
            $days = match ($preset) {
                'today', 'last_7_days' => 7,
                'last_30_days' => 30,
                default => (int) $from->diffInDays($to) + 1,
            };
            $wallEnd = match (true) {
                $to->eq($today) => $wallNow,
                $to->gt($today) && $last !== null => $last['end']->setTimezone($last['timezone'])->shiftTimezone('UTC'),
                default => $to->addDay(),
            };
            $previousFrom = $from->subDays($days);
            $previousUntil = $wallEnd->subDays($days);
            if ($preset === 'month_to_date') {
                $previousFrom = $from->subMonthNoOverflow();
                $previousUntil = $previousFrom->addDays($today->day - 1)->setTimeFrom($wallNow)->min($from);
            }
            $previous = ReportSegments::intersect($eras, $previousFrom, $previousUntil, $cutoff);
        }

        return [
            'start' => $start, 'end' => $end, 'now' => $cutoff, 'timezone' => $zone, 'preset' => $preset, 'comparison' => $comparison,
            'from' => $from->toDateString(), 'to' => $to->toDateString(), 'segments' => $segments,
            'comparison_start' => $previous[0]['start'] ?? null, 'comparison_end' => $previous === [] ? null : $previous[array_key_last($previous)]['end'],
            'comparison_segments' => $previous, 'comparison_from' => $previousFrom?->toDateString(),
            'elapsed_only' => $from->gt($today),
            'timezone_changed' => count($segments) > 1 || ($last !== null && $last['timezone'] !== $zone),
            'reference_before' => $transitions[0]['effective_at'] ?? $cutoff,
        ];
    }

    /** @param list<Era> $eras */
    private function validateCustom(array $eras, CarbonImmutable $from, CarbonImmutable $to, CarbonImmutable $today, CarbonImmutable $cutoff): void
    {
        $anniversary = $from->addYearNoOverflow();
        // A leap-day start has no anniversary day to subtract in the following year.
        $lastAllowed = $anniversary->day === $from->day ? $anniversary->subDay() : $anniversary;
        $errors = [];
        $tooLong = $to->gt($lastAllowed);
        $firstFutureDay = $tooLong ? $to->max($today->addDay()) : $from->max($today->addDay());
        for ($day = $firstFutureDay; $day->lte($to); $day = $day->addDay()) {
            if (ReportSegments::intersect($eras, $day, $day->addDay(), $cutoff) === []) {
                $errors[] = __('The end date cannot be in the future.');
                break;
            }
        }
        if ($tooLong) {
            $errors[] = __('Choose a reporting range of one year or less.');
        }
        if ($errors !== []) {
            throw ValidationException::withMessages(['to' => $errors]);
        }
    }
}
