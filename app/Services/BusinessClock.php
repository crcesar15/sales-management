<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\Batch;
use App\Models\Setting;
use App\Models\User;
use Carbon\CarbonImmutable;
use DateTimeInterface;
use Illuminate\Support\Facades\DB;
use LogicException;
use stdClass;

final class BusinessClock
{
    public const DEFAULT_TIMEZONE = 'America/La_Paz';

    private const TRANSITIONS = 'business_timezone_transitions';

    public function currentZone(bool $locked = false): string
    {
        return (string) Setting::get('timezone', self::DEFAULT_TIMEZONE, locked: $locked);
    }

    public function localNow(bool $locked = false): CarbonImmutable
    {
        return CarbonImmutable::now($this->currentZone($locked));
    }

    public function version(bool $locked = false): int
    {
        $query = DB::table(self::TRANSITIONS)->orderByDesc('version');
        if ($locked) {
            $query->lockForUpdate();
        }

        return (int) ($query->value('version') ?? 0);
    }

    public function lock(): void
    {
        if (DB::transactionLevel() === 0) {
            throw new LogicException('The business timezone lock requires a transaction.');
        }

        // A write takes the exclusive lock even when SELECT FOR UPDATE is unavailable or the row has not been initialized.
        DB::table('business_timezone_lock')->upsert([['id' => 1]], ['id'], ['id']);
    }

    /** @return list<array{version: int, old_timezone: string, new_timezone: string, effective_at: CarbonImmutable, actor_id: int}> */
    public function transitions(): array
    {
        $transitions = DB::table(self::TRANSITIONS)->orderBy('effective_at')->orderBy('version')->get()
            ->map(static fn (stdClass $row): array => [
                'version' => (int) $row->version,
                'old_timezone' => (string) $row->old_timezone,
                'new_timezone' => (string) $row->new_timezone,
                'effective_at' => CarbonImmutable::parse((string) $row->effective_at, 'UTC'),
                'actor_id' => (int) $row->actor_id,
            ])->all();

        return array_values($transitions);
    }

    /** @return array{date: string, source: 'reference'|'proven'} */
    public function classifyDate(DateTimeInterface $instant, ?string $provenBusinessDate = null): array
    {
        if ($provenBusinessDate !== null) {
            return ['date' => $provenBusinessDate, 'source' => 'proven'];
        }

        $currentZone = $this->currentZone();
        $transitions = $this->transitions();
        $zone = $transitions[0]['old_timezone'] ?? $currentZone;
        $source = 'reference';
        $instant = CarbonImmutable::instance($instant);
        foreach ($transitions as $transition) {
            if ($instant->lt($transition['effective_at'])) {
                break;
            }
            $zone = $transition['new_timezone'];
            $source = 'proven';
        }

        return ['date' => $instant->setTimezone($zone)->toDateString(), 'source' => $source];
    }

    /** Append only while holding the timezone lock in the Settings transaction. */
    public function recordTransition(int $version, string $from, string $to, User $actor): void
    {
        $instant = now()->toImmutable()->utc();
        $zones = ['old_timezone' => $from, 'new_timezone' => $to];

        DB::table(self::TRANSITIONS)->insert([
            ...$zones,
            'version' => $version,
            'effective_at' => $instant->format('Y-m-d H:i:s.u'),
            'actor_id' => $actor->id,
        ]);

        $oldDate = $instant->setTimezone($from)->toDateString();
        $newDate = $instant->setTimezone($to)->toDateString();
        if ($newDate < $oldDate) {
            Batch::query()->whereNull('expiry_transition_version')
                ->where('expiry_date', '>=', $newDate)->where('expiry_date', '<', $oldDate)
                ->toBase()->update(['expiry_transition_version' => $version]);
        }

        activity('business_timezone')->causedBy($actor)->event('updated')
            ->withProperties([...$zones, 'effective_at' => $instant->toISOString()])->log('updated');
    }
}
