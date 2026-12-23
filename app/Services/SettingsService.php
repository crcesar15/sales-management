<?php

declare(strict_types=1);

namespace App\Services;

use App\Enums\CashRegisterShiftStatus;
use App\Models\CashRegisterShift;
use App\Models\Setting;
use App\Models\User;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;
use LogicException;

final class SettingsService
{
    private const GROUP_KEYS = [
        'general' => ['business_name', 'business_address', 'business_phone', 'timezone', 'date_format', 'datetime_format'],
        'tax' => ['tax_rate'],
        'finance' => ['currency', 'currency_symbol', 'decimal_precision'],
    ];

    public function __construct(private readonly BusinessClock $clock) {}

    /** @param array<string, mixed> $data */
    public function updateGroup(string $group, array $data, ?User $actor = null): void
    {
        /** @var array{from: string, to: string, version: int}|null $confirmation */
        $confirmation = $group === 'general' ? Arr::pull($data, 'timezone_confirmation') : null;
        if (! isset(self::GROUP_KEYS[$group]) || $data === [] || array_diff(array_keys($data), self::GROUP_KEYS[$group]) !== []) {
            throw new InvalidArgumentException('Unsupported settings group or key.');
        }

        DB::transaction(function () use ($group, $data, $confirmation, $actor): void {
            $hasTimezone = array_key_exists('timezone', $data);
            if ($hasTimezone) {
                $this->clock->lock();
            }

            $keys = array_keys($data);
            $targets = Setting::query()->whereIn('key', $keys)->lockForUpdate()->get()->keyBy('key');
            foreach ($keys as $key) {
                if (! isset($targets[$key]) && $key === 'timezone') {
                    continue;
                }
                if (! isset($targets[$key]) || $targets[$key]->group !== $group) {
                    throw new InvalidArgumentException("Setting {$key} is missing or belongs to another group.");
                }
            }

            $from = $targets->get('timezone')->value ?? BusinessClock::DEFAULT_TIMEZONE;
            $to = $hasTimezone ? (string) $data['timezone'] : $from;
            $version = $hasTimezone ? $this->activationVersion($from, $to, $confirmation) : null;

            foreach ($keys as $key) {
                if ($key === 'timezone' && ! isset($targets[$key])) {
                    if ($version !== null) {
                        Setting::query()->createQuietly(['key' => $key, 'value' => $to, 'name' => 'Timezone', 'group' => $group]);
                    }

                    continue;
                }

                Setting::query()->where('key', $key)->update(['value' => (string) $data[$key]]);
            }

            if ($version !== null) {
                $this->clock->recordTransition($version, $from, $to, $actor ?? throw new LogicException('Timezone activation requires an actor.'));
                app(ReplacementCostService::class)->clearUnavailableReferences();
            }
        });
    }

    /** @return array<string, array<string, string>> */
    public function all(): array
    {
        $settings = Setting::all()
            ->groupBy('group')
            ->map(fn ($items) => $items->pluck('value', 'key'))
            ->toArray();
        $settings['general']['timezone'] ??= BusinessClock::DEFAULT_TIMEZONE;

        return $settings;
    }

    /** @param array{from: string, to: string, version: int}|null $confirmation */
    private function activationVersion(string $from, string $to, ?array $confirmation): ?int
    {
        if ($confirmation === null) {
            if ($from === $to) {
                return null;
            }

            throw ValidationException::withMessages(['timezone_confirmation' => 'Confirm the business timezone change.']);
        }
        if ($confirmation['to'] !== $to) {
            throw ValidationException::withMessages(['timezone_confirmation' => 'The confirmed timezone does not match the requested timezone.']);
        }

        $version = $this->clock->version(locked: true);
        if ($confirmation['from'] !== $from || $confirmation['version'] !== $version) {
            throw new InvalidArgumentException('The business timezone changed. Review and confirm the change again.');
        }
        if ($from === $to) {
            return null;
        }
        if (CashRegisterShift::query()->where('status', CashRegisterShiftStatus::OPEN)->lockForUpdate()->first(['id']) !== null) {
            throw new InvalidArgumentException('Close all open cash register shifts before changing the business timezone.');
        }

        return $version + 1;
    }
}
