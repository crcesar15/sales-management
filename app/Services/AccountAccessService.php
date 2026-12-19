<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\User;
use Closure;
use Illuminate\Support\Facades\DB;
use LogicException;

final class AccountAccessService
{
    public const SESSION_KEY = 'account_access.generation';

    public static function acceptsBrowserGeneration(?string $current, ?string $bound): bool
    {
        if ($current === null) {
            return $bound === null;
        }

        return $bound !== null && hash_equals($current, $bound);
    }

    /**
     * @param  Closure(): bool  $attempt
     */
    public function attemptLogin(string $username, Closure $attempt): bool
    {
        return DB::transaction(function () use ($username, $attempt): bool {
            $user = User::query()->where('username', $username)->lockForUpdate()->first();
            $authenticated = $attempt();

            if ($user === null && $authenticated) {
                throw new LogicException('Login identity changed during authentication.');
            }

            return $authenticated;
        });
    }
}
