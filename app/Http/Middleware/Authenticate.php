<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use Illuminate\Auth\Middleware\Authenticate as Middleware;
use Illuminate\Auth\Recaller;
use Illuminate\Auth\SessionGuard;
use Illuminate\Http\Request;

final class Authenticate extends Middleware
{
    /** @param array<int, string|null> $guards */
    protected function authenticate($request, array $guards): void
    {
        if ($guards === ['sanctum'] && $request->is('api/user', 'api/v1/*')
            && $request->hasSession()) {
            $guard = $this->auth->guard('web');
            if ($guard instanceof SessionGuard) {
                $sessionIdentity = $request->session()->get($guard->getName());
                $hasSessionIdentity = $sessionIdentity !== null;
                $recaller = $request->cookies->get($guard->getRecallerName());
                $hasRememberedIdentity = is_string($recaller) && (new Recaller($recaller))->valid();

                if ($hasSessionIdentity || $hasRememberedIdentity) {
                    $user = $guard->user();
                    $resolvedIdentity = $user?->getAuthIdentifier();
                    if ($user === null || ($hasSessionIdentity
                        && ((! is_int($sessionIdentity) && ! is_string($sessionIdentity))
                            || (! is_int($resolvedIdentity) && ! is_string($resolvedIdentity))
                            || (string) $sessionIdentity !== (string) $resolvedIdentity))) {
                        if ($hasSessionIdentity && $user !== null) {
                            $guard->logoutCurrentDevice();
                            $request->session()->invalidate();
                            $request->session()->regenerateToken();
                        }

                        $this->unauthenticated($request, $guards);
                    }
                }
            } else {
                $this->unauthenticated($request, $guards);
            }
        }

        parent::authenticate($request, $guards);
    }

    /**
     * Get the path the user should be redirected to when they are not authenticated.
     */
    protected function redirectTo(Request $request): ?string
    {
        return $request->expectsJson() ? null : route('login');
    }
}
