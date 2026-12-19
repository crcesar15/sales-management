<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Models\User;
use App\Services\AccountAccessService;
use App\Services\RequestPermissionRegistrar;
use Closure;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Auth\SessionGuard;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Laravel\Sanctum\Contracts\HasAbilities;
use Laravel\Sanctum\TransientToken;
use LogicException;
use Spatie\Permission\PermissionRegistrar;
use Symfony\Component\HttpFoundation\Response;

final class EnsureAccountAccess
{
    public function handle(Request $request, Closure $next): Response
    {
        $actor = $request->user();
        $current = $actor instanceof User ? User::query()->whereKey($actor->getKey())->first() : null;
        /** @var HasAbilities|null $token */
        $token = $actor instanceof User ? $actor->currentAccessToken() : null;
        $browser = $token === null || $token instanceof TransientToken;
        $generation = $current?->getRawOriginal('admin_password_generation');
        $bound = $request->hasSession() ? $request->session()->get(AccountAccessService::SESSION_KEY) : null;
        $validGeneration = ($generation === null || (is_string($generation) && Str::isUuid($generation)))
            && (! $browser || $bound === null || (is_string($bound) && Str::isUuid($bound)));

        if (! $current || $current->status !== 'active' || $current->trashed()
            || ! $validGeneration
            || ($browser && (! $request->hasSession()
                || ! AccountAccessService::acceptsBrowserGeneration(
                    $generation,
                    $bound,
                )))) {
            if ($browser && $request->hasSession()) {
                $guard = auth()->guard('web');
                if ($guard instanceof SessionGuard) {
                    $guard->logoutCurrentDevice();
                }
                $request->session()->invalidate();
                $request->session()->regenerateToken();
            }

            if ($request->is('api/*')) {
                return response()->json(['message' => 'Unauthenticated.'], 401);
            }

            throw new AuthenticationException('Unauthenticated.', [], $request->expectsJson() ? null : route('login'));
        }

        $actor->setRawAttributes($current->getAttributes(), true);
        $actor->unsetRelations();

        return $this->withPermissionRegistrar(app(PermissionRegistrar::class), fn (): Response => $next($request));
    }

    /** @param Closure(): Response $next */
    private function withPermissionRegistrar(PermissionRegistrar $registrar, Closure $next): Response
    {
        if ($registrar instanceof RequestPermissionRegistrar) {
            return $registrar->withRequestCache($next);
        }

        throw new LogicException('Request permission registrar is not available.');
    }
}
