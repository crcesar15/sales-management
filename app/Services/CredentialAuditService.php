<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\User;
use Illuminate\Contracts\Auth\Authenticatable;

final class CredentialAuditService
{
    public const LOG_NAME = 'auth';

    public const FORMAT_VERSION = 1;

    public const LOGIN_SUCCEEDED = 'login_succeeded';

    public const LOGIN_FAILED = 'login_failed';

    public const LOGGED_OUT = 'logged_out';

    public const PASSWORD_CHANGED = 'password_changed';

    public static function isAuditableIdentifier(string $value): bool
    {
        // Existing API usernames allow Unicode text. Do not retain control characters.
        return preg_match('/\A[\p{L}\p{M}\p{N}\p{P}\p{S}\p{Zs}]{1,50}\z/u', $value) === 1;
    }

    public function record(User $subject, string $source, ?Authenticatable $actor): void
    {
        $this->write(self::PASSWORD_CHANGED, 'Password changed', $subject, $actor, ['source' => $source]);
    }

    public function recordLogin(?Authenticatable $actor): void
    {
        $this->write(self::LOGIN_SUCCEEDED, 'Login succeeded', $actor instanceof User ? $actor : null, $actor);
    }

    public function recordFailedLogin(string $identifier, string $submittedPassword): void
    {
        $properties = self::isAuditableIdentifier($identifier) && $identifier !== mb_trim($submittedPassword)
            ? ['attempted_identifier' => $identifier]
            : [];
        $this->write(self::LOGIN_FAILED, 'Login failed', null, null, $properties);
    }

    public function recordLogout(?Authenticatable $actor): void
    {
        $this->write(self::LOGGED_OUT, 'Logged out', $actor instanceof User ? $actor : null, $actor);
    }

    /** @param array<string, string> $properties */
    private function write(string $event, string $description, ?User $subject, ?Authenticatable $actor, array $properties = []): void
    {
        $ip = request()->ip();
        $entry = activity(self::LOG_NAME)
            ->event($event)
            ->withProperties([
                'access_audit_version' => self::FORMAT_VERSION,
                'client_ip' => is_string($ip) && filter_var($ip, FILTER_VALIDATE_IP) !== false ? $ip : null,
                ...$properties,
            ]);

        if ($subject !== null) {
            $entry->performedOn($subject);
        }

        if ($actor instanceof User) {
            $entry->causedBy($actor);
        } else {
            $entry->causedByAnonymous();
        }

        $entry->log($description);
    }
}
