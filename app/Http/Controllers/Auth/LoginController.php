<?php

declare(strict_types=1);

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Providers\RouteServiceProvider;
use App\Services\AccountAccessService;
use App\Services\CredentialAuditService;
use Illuminate\Auth\SessionGuard;
use Illuminate\Foundation\Auth\AuthenticatesUsers;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Throwable;

final class LoginController extends Controller
{
    use AuthenticatesUsers {
        logout as private performLogout;
    }

    /*
    |--------------------------------------------------------------------------
    | Login Controller
    |--------------------------------------------------------------------------
    |
    | This controller handles authenticating users for the application and
    | redirecting them to your home screen. The controller uses a trait
    | to conveniently provide its functionality to your applications.
    |
    */

    /**
     * Where to redirect users after login.
     */
    // @phpstan-ignore-next-line
    private string $redirectTo = RouteServiceProvider::HOME;

    /**
     * Create a new controller instance.
     *
     * @return void
     */
    public function __construct(private readonly CredentialAuditService $credentialAudit)
    {
        $this->middleware('guest')->except('logout');
    }

    public function username(): string
    {
        return 'username';
    }

    public function logout(Request $request): RedirectResponse|JsonResponse
    {
        $actor = $this->guard()->user();
        $response = $this->performLogout($request);
        $this->credentialAudit->recordLogout($actor);

        return $response;
    }

    protected function attemptLogin(Request $request): bool
    {
        $identifier = $request->string($this->username())->value();
        try {
            return app(AccountAccessService::class)->attemptLogin($identifier, function () use ($request, $identifier): bool {
                $guard = $this->guard();
                $authenticated = $guard->attempt($this->credentials($request), $request->boolean('remember'));
                if ($authenticated) {
                    $this->credentialAudit->recordLogin($guard->user());
                } else {
                    $this->credentialAudit->recordFailedLogin($identifier, $request->string('password')->value());
                }

                return $authenticated;
            });
        } catch (Throwable $exception) {
            $guard = $this->guard();
            if ($guard instanceof SessionGuard) {
                $guard->logoutCurrentDevice();
            }
            if ($request->hasSession()) {
                $request->session()->invalidate();
                $request->session()->regenerateToken();
            }

            throw $exception;
        }
    }
}
