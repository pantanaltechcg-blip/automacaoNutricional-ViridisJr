<?php

declare(strict_types=1);

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\UserAccessService;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class LoginController extends Controller
{
    public function show(UserAccessService $accessService): View|RedirectResponse
    {
        if (Auth::check()) {
            return redirect()->route('recipes.index');
        }

        if (! $accessService->hasAnyUser()) {
            return redirect()->route('setup.show');
        }

        return view('auth.login');
    }

    public function store(Request $request, UserAccessService $accessService): RedirectResponse
    {
        if (! $accessService->hasAnyUser()) {
            return redirect()->route('setup.show');
        }

        $credentials = $request->validate([
            'email' => ['required', 'email'],
            'password' => ['required', 'string'],
        ]);

        $email = mb_strtolower(trim($credentials['email']));
        $remember = $request->boolean('remember');

        if (! Auth::attempt(['email' => $email, 'password' => $credentials['password']], $remember)) {
            return back()
                ->withInput($request->only('email', 'remember'))
                ->withErrors(['email' => 'E-mail ou senha inválidos.']);
        }

        /** @var ?User $user */
        $user = Auth::user();
        if (! $user instanceof User || ! $user->isActive()) {
            Auth::logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            return back()
                ->withInput($request->only('email'))
                ->withErrors(['email' => 'Sua conta está desativada. Entre em contato com um administrador.']);
        }

        $user->update(['last_login_at' => now()]);
        $request->session()->regenerate();

        return redirect()->intended(route('recipes.index'));
    }

    public function destroy(Request $request): RedirectResponse
    {
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('login');
    }
}
