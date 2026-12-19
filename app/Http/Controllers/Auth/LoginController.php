<?php

declare(strict_types=1);

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Providers\RouteServiceProvider;
use App\Services\AccountAccessService;
use Illuminate\Auth\SessionGuard;
use Illuminate\Foundation\Auth\AuthenticatesUsers;
use Illuminate\Http\Request;
use Throwable;

final class LoginController extends Controller
{
    use AuthenticatesUsers;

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
    public function __construct()
    {
        $this->middleware('guest')->except('logout');
    }

    public function username(): string
    {
        return 'username';
    }

    protected function attemptLogin(Request $request): bool
    {
        try {
            return app(AccountAccessService::class)->attemptLogin(
                $request->string($this->username())->value(),
                fn (): bool => $this->guard()->attempt($this->credentials($request), $request->boolean('remember')),
            );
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
