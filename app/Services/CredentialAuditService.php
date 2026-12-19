<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\User;
use Illuminate\Contracts\Auth\Authenticatable;

final class CredentialAuditService
{
    public function record(User $subject, string $source, ?Authenticatable $actor): void
    {
        $entry = activity('auth')
            ->performedOn($subject)
            ->event('password_changed')
            ->withProperties(['source' => $source, 'client_ip' => request()->ip()]);

        if ($actor instanceof User) {
            $entry->causedBy($actor);
        } else {
            $entry->causedByAnonymous();
        }

        $entry->log('Password changed');
    }
}
