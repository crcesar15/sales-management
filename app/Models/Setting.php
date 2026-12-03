<?php

declare(strict_types=1);

namespace App\Models;

use App\Services\SettingsCacheInvalidator;
use Database\Factories\SettingFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Cache;
use InvalidArgumentException;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;

final class Setting extends Model
{
    /** @use HasFactory<SettingFactory> */
    use HasFactory;

    use LogsActivity;

    protected $fillable = [
        'key',
        'value',
        'name',
        'group',
    ];

    // ─── Type Casting ─────────────────────────────────────────────────────────

    /** @var array<int, string> */
    private static array $floatKeys = ['tax_rate'];

    /** @var array<int, string> */
    private static array $intKeys = ['expiry_alert_days'];

    // ─── Static Helper Methods ────────────────────────────────────────────────

    /**
     * Get a setting value by key, with optional default.
     * Value is cast to the appropriate type automatically.
     *
     * @phpstan-return ($default is null ? (string|float|null) : (string|float|null))
     */
    public static function get(string $key, mixed $default = null): mixed
    {
        $cacheKey = "settings.{$key}";
        $read = fn () => self::where('key', $key)->value('value');
        $value = (new self)->getConnection()->transactionLevel() > 0
            ? Cache::get($cacheKey, $read)
            : Cache::rememberForever($cacheKey, $read);

        if ($value === null) {
            return $default;
        }

        return self::castValue($key, $value);
    }

    /**
     * Set a setting value by key and flush the per-key and per-group caches.
     *
     * @throws InvalidArgumentException When the setting key does not exist.
     */
    public static function set(string $key, mixed $value): void
    {
        $setting = self::where('key', $key)->first();

        if ($setting === null) {
            throw new InvalidArgumentException("Setting {$key} not found.");
        }

        $setting->update(['value' => (string) $value]);

        SettingsCacheInvalidator::afterCommit([$key], $setting->group);
    }

    /**
     * Get all settings for a group as a key-value array.
     *
     * @return array<string, string|null>
     */
    public static function group(string $group): array
    {
        $cacheKey = "settings.group.{$group}";
        $read = fn () => self::where('group', $group)->pluck('value', 'key')->toArray();

        return (new self)->getConnection()->transactionLevel() > 0
            ? Cache::get($cacheKey, $read)
            : Cache::rememberForever($cacheKey, $read);
    }

    // ─── Activity Log ─────────────────────────────────────────────────────────

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->logFillable()
            ->logOnlyDirty()
            ->useLogName('setting')
            ->dontSubmitEmptyLogs();
    }

    private static function castValue(string $key, string $value): mixed
    {
        if (in_array($key, self::$floatKeys)) {
            return (float) $value;
        }

        if (in_array($key, self::$intKeys)) {
            return (int) $value;
        }

        return $value;
    }
}
