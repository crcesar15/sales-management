<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\Setting;
use Illuminate\Support\Facades\Cache;

final class SettingsCacheInvalidator
{
    /** @param list<string> $keys */
    public static function afterCommit(array $keys, string $group): void
    {
        $connection = (new Setting)->getConnection();
        $invalidate = static function () use ($keys, $group): void {
            foreach ($keys as $key) {
                Cache::forget("settings.{$key}");
            }

            Cache::forget("settings.group.{$group}");
            Cache::forget('settings');
        };

        if ($connection->transactionLevel() > 0) {
            $connection->afterCommit($invalidate);
        } else {
            $invalidate();
        }
    }
}
