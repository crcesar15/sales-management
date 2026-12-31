<?php

declare(strict_types=1);

namespace App\Http\Resources\ActivityLog;

use App\Models\User;
use App\Services\CredentialAuditService as Audit;
use Spatie\Activitylog\Models\Activity;

final class AuthenticationAuditProjection
{
    /** @return array{description: string, actor: string, context: array<string, string|null>}|null */
    public static function project(Activity $activity): ?array
    {
        $properties = $activity->properties;
        if ($activity->log_name !== Audit::LOG_NAME || $properties?->get('access_audit_version') !== Audit::FORMAT_VERSION) {
            return null;
        }

        $event = $activity->event;
        $source = $properties->get('source');
        $description = match ($event) {
            Audit::LOGIN_SUCCEEDED => 'Login succeeded',
            Audit::LOGIN_FAILED => 'Login failed',
            Audit::LOGGED_OUT => 'Logged out',
            Audit::PASSWORD_CHANGED => $source === 'email_recovery' ? 'Password reset completed' : 'Password changed',
            default => null,
        };
        if ($description === null) {
            return null;
        }

        $ip = $properties->get('client_ip');
        $context = ['client_ip' => is_string($ip) && filter_var($ip, FILTER_VALIDATE_IP) !== false ? $ip : null];
        $actor = 'unavailable';
        if ($event === Audit::LOGIN_FAILED) {
            $actor = 'unverified_attempt';
            $identifier = $properties->get('attempted_identifier');
            if (is_string($identifier) && Audit::isAuditableIdentifier($identifier)) {
                $context['attempted_identifier'] = $identifier;
            }
        } elseif ($activity->causer_type === User::class && $activity->causer_id !== null) {
            $actor = 'verified';
        }

        if ($event === Audit::PASSWORD_CHANGED && in_array($source, ['admin_replacement', 'own_change', 'email_recovery'], true)) {
            $context['source'] = $source;
        }

        return ['description' => $description, 'actor' => $actor, 'context' => $context];
    }
}
