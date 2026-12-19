<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

final class EnsurePasswordChanged
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        if ($user instanceof User && $user->must_change_password) {
            if ($request->is('api/*')) {
                return response()->json(['message' => 'Password change required.', 'code' => 'password_change_required'], 403);
            }

            return redirect()->route('password.change-required.show');
        }

        return $next($request);
    }
}
