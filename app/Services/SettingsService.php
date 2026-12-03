<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\Setting;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

final class SettingsService
{
    private const GROUP_KEYS = [
        'general' => ['business_name', 'business_address', 'business_phone', 'timezone', 'date_format', 'datetime_format'],
        'tax' => ['tax_rate'],
        'finance' => ['currency', 'currency_symbol', 'decimal_precision'],
    ];

    /** @param array<string, mixed> $data */
    public function updateGroup(string $group, array $data): void
    {
        if (! isset(self::GROUP_KEYS[$group]) || $data === [] || array_diff(array_keys($data), self::GROUP_KEYS[$group]) !== []) {
            throw new InvalidArgumentException('Unsupported settings group or key.');
        }

        DB::transaction(function () use ($group, $data): void {
            $keys = array_keys($data);
            $targets = Setting::query()->whereIn('key', $keys)->lockForUpdate()->get()->keyBy('key');

            foreach ($keys as $key) {
                if (! isset($targets[$key]) || $targets[$key]->group !== $group) {
                    throw new InvalidArgumentException("Setting {$key} is missing or belongs to another group.");
                }
            }

            // AUD-04 can observe this group transaction without treating rolled-back writes as completed.
            foreach ($keys as $key) {
                Setting::query()->where('key', $key)->update(['value' => (string) $data[$key]]);
            }

            SettingsCacheInvalidator::afterCommit($keys, $group);
        });
    }

    /**
     * Get all settings as a nested array grouped by group.
     */
    /**
     * @return array<string, array<string, string>>
     */
    public function all(): array
    {
        return Setting::all()
            ->groupBy('group')
            ->map(fn ($items) => $items->pluck('value', 'key'))
            ->toArray();
    }
}
