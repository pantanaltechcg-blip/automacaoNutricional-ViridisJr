<?php

declare(strict_types=1);

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Services\UserAccessService;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rules\Password;

class InitialSetupController extends Controller
{
    public function show(UserAccessService $accessService): View|RedirectResponse
    {
        if ($accessService->hasAnyUser()) {
            return redirect()
                ->route('login')
                ->with('status', 'O primeiro administrador já está configurado. Faça login ou solicite um link de convite.');
        }

        return view('auth.setup');
    }

    public function store(Request $request, UserAccessService $accessService): RedirectResponse
    {
        if (Auth::check()) {
            return redirect()->route('admin.dashboard');
        }

        if ($accessService->hasAnyUser()) {
            abort(403, 'O cadastro inicial já foi concluído. Novos usuários precisam de link de convite do administrador.');
        }

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'string', 'email', 'max:255'],
            'password' => ['required', 'confirmed', Password::min(8)],
        ]);

        $admin = $accessService->registerFirstAdmin($validated);

        Auth::login($admin);
        $request->session()->regenerate();

        return redirect()
            ->route('admin.dashboard')
            ->with('status', 'Conta de administrador inicial criada com sucesso! Você já pode convidar sua equipe pelo painel abaixo.');
    }
}
