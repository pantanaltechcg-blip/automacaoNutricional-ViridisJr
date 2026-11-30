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

class InvitationRegistrationController extends Controller
{
    public function show(string $token, UserAccessService $accessService): View
    {
        $invitation = $accessService->findInvitationByRawToken($token);

        return view('auth.invite', [
            'token' => $token,
            'invitation' => $invitation,
            'isValid' => $invitation !== null && $invitation->isUsable(),
        ]);
    }

    public function store(
        string $token,
        Request $request,
        UserAccessService $accessService,
    ): RedirectResponse {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'password' => ['required', 'confirmed', Password::min(8)],
        ]);

        $user = $accessService->acceptInvitation(
            $token,
            $validated['name'],
            $validated['password'],
        );

        Auth::login($user);
        $request->session()->regenerate();

        return redirect()
            ->route('recipes.index')
            ->with('status', 'Conta criada com sucesso! Bem-vindo(a) ao RótuloNutri.');
    }
}
