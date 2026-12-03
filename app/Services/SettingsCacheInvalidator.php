<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\Setting;
use Closure;
use Illuminate\Contracts\Cache\LockProvider;
use Illuminate\Support\Facades\Cache;

final class SettingsCacheInvalidator
{
    /**
     * @template TValue
     *
     * @param  Closure(): TValue  $read
     * @return TValue
     */
    public static function remember(string $key, Closure $read): mixed
    {
        $store = Cache::store()->getStore();

        if (! $store instanceof LockProvider) {
            return $read();
        }

        if ((new Setting)->getConnection()->transactionLevel() > 0) {
            return Cache::get($key, $read);
        }

        $value = Cache::get($key);

        if ($value !== null) {
            return $value;
        }

        return $store->lock('settings.cache.coordination', 30)->block(
            10,
            fn () => Cache::rememberForever($key, $read),
        );
    }

    /** @param list<string> $keys */
    public static function afterCommit(array $keys, string $group): void
    {
        self::deferInvalidation(static function () use ($keys, $group): void {
            foreach ($keys as $key) {
                Cache::forget("settings.{$key}");
            }

            Cache::forget("settings.group.{$group}");
            Cache::forget('settings');
        });
    }

    public static function sharedAfterCommit(): void
    {
        self::deferInvalidation(static function (): void {
            Cache::forget('settings');
        });
    }

    private static function deferInvalidation(Closure $invalidate): void
    {
        $connection = (new Setting)->getConnection();
        $coordinated = static function () use ($invalidate): void {
            $store = Cache::store()->getStore();

            if (! $store instanceof LockProvider) {
                $invalidate();

                return;
            }

            $store->lock('settings.cache.coordination', 30)->block(10, $invalidate);
        };

        if ($connection->transactionLevel() > 0) {
            $connection->afterCommit($coordinated);
        } else {
            $coordinated();
        }
    }
}
