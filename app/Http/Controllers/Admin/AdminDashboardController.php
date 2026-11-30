<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Models\UserInvitation;
use App\Services\UserAccessService;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class AdminDashboardController extends Controller
{
    public function index(UserAccessService $accessService): View
    {
        $users = User::query()
            ->with('invitedBy')
            ->orderByDesc('role')
            ->orderBy('name')
            ->get();

        $invitations = UserInvitation::query()
            ->with(['invitedBy', 'acceptedUser'])
            ->orderByDesc('id')
            ->limit(50)
            ->get();

        return view('admin.dashboard', [
            'stats' => $accessService->adminDashboardStats(),
            'users' => $users,
            'invitations' => $invitations,
        ]);
    }

    public function storeInvitation(Request $request, UserAccessService $accessService): RedirectResponse
    {
        $validated = $request->validate([
            'email' => ['required', 'string', 'email', 'max:255'],
            'role' => ['required', 'string', Rule::in([User::ROLE_MEMBER, User::ROLE_ADMIN])],
            'expires_in_days' => ['required', 'integer', Rule::in([1, 7, 30])],
        ]);

        /** @var User $admin */
        $admin = $request->user();

        $created = $accessService->createInvitation(
            $admin,
            $validated['email'],
            $validated['role'],
            (int) $validated['expires_in_days'],
        );

        return redirect()
            ->route('admin.dashboard')
            ->with('generated_invite', [
                'email' => $created['invitation']->email,
                'role' => $created['invitation']->role,
                'url' => $created['invite_url'],
                'expires_at' => $created['invitation']->expires_at->format('d/m/Y H:i'),
            ]);
    }

    public function revokeInvitation(
        UserInvitation $invitation,
        UserAccessService $accessService,
    ): RedirectResponse {
        $accessService->revokeInvitation($invitation);

        return redirect()
            ->route('admin.dashboard')
            ->with('status', "Convite para {$invitation->email} revogado com sucesso.");
    }

    public function toggleUserStatus(
        User $user,
        Request $request,
        UserAccessService $accessService,
    ): RedirectResponse {
        /** @var User $actor */
        $actor = $request->user();
        $updated = $accessService->toggleUserActive($actor, $user);

        $stateLabel = $updated->isActive() ? 'reativada' : 'desativada';

        return redirect()
            ->route('admin.dashboard')
            ->with('status', "Conta de {$updated->name} {$stateLabel} com sucesso.");
    }

    public function updateUserRole(
        User $user,
        Request $request,
        UserAccessService $accessService,
    ): RedirectResponse {
        $validated = $request->validate([
            'role' => ['required', 'string', Rule::in([User::ROLE_MEMBER, User::ROLE_ADMIN])],
        ]);

        /** @var User $actor */
        $actor = $request->user();
        $updated = $accessService->updateUserRole($actor, $user, $validated['role']);
        $roleLabel = $updated->isAdmin() ? 'Administrador' : 'Membro';

        return redirect()
            ->route('admin.dashboard')
            ->with('status', "Papel de {$updated->name} atualizado para {$roleLabel}.");
    }
}
