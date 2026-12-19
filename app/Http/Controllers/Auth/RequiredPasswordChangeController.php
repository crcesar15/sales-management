<?php

declare(strict_types=1);

namespace App\Http\Controllers\Auth;

use App\Enums\UserLocale;
use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\RequiredPasswordChangeRequest;
use App\Models\User;
use App\Services\UserService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\ViewErrorBag;
use Inertia\Inertia;
use Inertia\Response;

final class RequiredPasswordChangeController extends Controller
{
    public function __construct(private readonly UserService $users) {}

    public function show(): Response
    {
        $bag = session('errors');

        Inertia::setRootView('layouts.app');

        return Inertia::render('Auth/RequiredPasswordChange', [
            'errors' => $bag instanceof ViewErrorBag ? $bag->getBag('default')->getMessages() : (object) [],
            'locale' => (UserLocale::tryFrom(app()->getLocale()) ?? UserLocale::SPANISH)->value,
        ]);
    }

    public function update(RequiredPasswordChangeRequest $request): RedirectResponse
    {
        $user = $request->user();
        abort_unless($user instanceof User, 403);
        $this->users->changeRequiredPassword($user, $request->string('current_password')->value(), $request->string('password')->value());

        return redirect()->route('home');
    }
}
