<?php

declare(strict_types=1);

namespace App\Listeners;

use App\Models\User;
use App\Services\AccountAccessService;
use Illuminate\Auth\Events\Login;

final class BindAccountAccessGeneration
{
    public function handle(Login $event): void
    {
        if ($event->guard !== 'web' || ! $event->user instanceof User || ! request()->hasSession()) {
            return;
        }

        request()->session()->put(AccountAccessService::SESSION_KEY, $event->user->getRawOriginal('admin_password_generation'));
    }
}
