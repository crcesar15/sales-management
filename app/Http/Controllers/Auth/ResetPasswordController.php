<?php

declare(strict_types=1);

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\CompletePasswordRecoveryRequest;
use App\Models\User;
use App\Providers\RouteServiceProvider;
use App\Services\UserService;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Foundation\Auth\ResetsPasswords;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;

final class ResetPasswordController extends Controller
{
    use ResetsPasswords {
        reset as private performReset;
    }

    /**
     * Where to redirect users after resetting their password.
     */
    // @phpstan-ignore-next-line
    private string $redirectTo = RouteServiceProvider::HOME;

    public function __construct(private readonly UserService $users) {}

    public function reset(CompletePasswordRecoveryRequest $request): RedirectResponse|JsonResponse
    {
        return $this->performReset($request);
    }

    /**
     * @param  mixed  $user
     * @param  string  $password
     */
    protected function resetPassword($user, $password): void
    {
        abort_unless($user instanceof User, 403);
        $user = $this->users->resetRecoveredPassword($user, $password);
        event(new PasswordReset($user));
        $this->guard()->login($user);
    }

    /*
    |--------------------------------------------------------------------------
    | Password Reset Controller
    |--------------------------------------------------------------------------
    |
    | This controller is responsible for handling password reset requests
    | and uses a simple trait to include this behavior. You're free to
    | explore this trait and override any methods you wish to tweak.
    |
    */

}
