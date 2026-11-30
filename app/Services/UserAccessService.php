<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\DeclaredNutritionCalculation;
use App\Models\Recipe;
use App\Models\User;
use App\Models\UserInvitation;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class UserAccessService
{
    public function hasAnyUser(): bool
    {
        return User::query()->exists();
    }

    /**
     * Registra o primeiro usuário do sistema como administrador (somente quando não existe nenhum usuário).
     *
     * @param  array{name: string, email: string, password: string}  $data
     */
    public function registerFirstAdmin(array $data): User
    {
        return DB::transaction(function () use ($data): User {
            if (DB::connection()->getDriverName() === 'pgsql') {
                DB::statement('SELECT pg_advisory_xact_lock(78421001)');
            }

            if (User::query()->exists()) {
                throw ValidationException::withMessages([
                    'email' => 'O primeiro administrador já foi cadastrado. Novos usuários só podem entrar por link de convite.',
                ]);
            }

            return User::query()->create([
                'name' => trim($data['name']),
                'email' => mb_strtolower(trim($data['email'])),
                'password' => $data['password'],
                'role' => User::ROLE_ADMIN,
                'is_active' => true,
                'last_login_at' => now(),
            ]);
        });
    }

    /**
     * Cria um convite único com token criptográfico (salvo como SHA-256) e retorna a URL pronta para compartilhamento.
     *
     * @return array{invitation: UserInvitation, raw_token: string, invite_url: string}
     */
    public function createInvitation(
        User $admin,
        string $email,
        string $role = User::ROLE_MEMBER,
        int $expiresInDays = 7,
    ): array {
        $normalizedEmail = mb_strtolower(trim($email));

        if (User::query()->whereRaw('LOWER(email) = ?', [$normalizedEmail])->exists()) {
            throw ValidationException::withMessages([
                'email' => 'Já existe um usuário cadastrado com este e-mail.',
            ]);
        }

        if (! in_array($role, [User::ROLE_ADMIN, User::ROLE_MEMBER], true)) {
            throw ValidationException::withMessages([
                'role' => 'Papel inválido para o convite.',
            ]);
        }

        $days = max(1, min(30, $expiresInDays));

        return DB::transaction(function () use ($admin, $normalizedEmail, $role, $days): array {
            // Revoga convites pendentes anteriores para o mesmo e-mail
            UserInvitation::query()
                ->whereRaw('LOWER(email) = ?', [$normalizedEmail])
                ->whereNull('accepted_at')
                ->whereNull('revoked_at')
                ->update(['revoked_at' => now()]);

            $rawToken = bin2hex(random_bytes(32));
            $tokenHash = hash('sha256', $rawToken);

            $invitation = UserInvitation::query()->create([
                'email' => $normalizedEmail,
                'role' => $role,
                'token_hash' => $tokenHash,
                'invited_by_user_id' => (int) $admin->id,
                'expires_at' => now()->addDays($days),
            ]);

            return [
                'invitation' => $invitation,
                'raw_token' => $rawToken,
                'invite_url' => route('invitations.show', ['token' => $rawToken]),
            ];
        });
    }

    public function findInvitationByRawToken(string $rawToken): ?UserInvitation
    {
        if (trim($rawToken) === '') {
            return null;
        }

        return UserInvitation::query()
            ->with('invitedBy')
            ->where('token_hash', hash('sha256', $rawToken))
            ->first();
    }

    public function acceptInvitation(string $rawToken, string $name, string $password): User
    {
        return DB::transaction(function () use ($rawToken, $name, $password): User {
            $invitation = UserInvitation::query()
                ->where('token_hash', hash('sha256', $rawToken))
                ->lockForUpdate()
                ->first();

            if (! $invitation instanceof UserInvitation || ! $invitation->isUsable()) {
                throw ValidationException::withMessages([
                    'token' => 'Este link de convite é inválido, já foi utilizado, foi revogado ou expirou.',
                ]);
            }

            $normalizedEmail = mb_strtolower(trim($invitation->email));

            if (User::query()->whereRaw('LOWER(email) = ?', [$normalizedEmail])->exists()) {
                throw ValidationException::withMessages([
                    'email' => 'Já existe uma conta cadastrada para este e-mail.',
                ]);
            }

            $user = User::query()->create([
                'name' => trim($name),
                'email' => $normalizedEmail,
                'password' => $password,
                'role' => $invitation->role,
                'is_active' => true,
                'invited_by_user_id' => $invitation->invited_by_user_id,
                'last_login_at' => now(),
            ]);

            $invitation->update([
                'accepted_at' => now(),
                'accepted_user_id' => (int) $user->id,
            ]);

            return $user;
        });
    }

    public function revokeInvitation(UserInvitation $invitation): void
    {
        if ($invitation->accepted_at !== null) {
            throw ValidationException::withMessages([
                'invitation' => 'Não é possível revogar um convite que já foi aceito.',
            ]);
        }

        if ($invitation->revoked_at === null) {
            $invitation->update(['revoked_at' => now()]);
        }
    }

    public function toggleUserActive(User $actor, User $target): User
    {
        if ((int) $actor->id === (int) $target->id) {
            throw ValidationException::withMessages([
                'user' => 'Você não pode desativar sua própria conta.',
            ]);
        }

        if ($target->isActive() && $target->isAdmin() && $this->activeAdminsCount() <= 1) {
            throw ValidationException::withMessages([
                'user' => 'Não é possível desativar o último administrador ativo do sistema.',
            ]);
        }

        $target->update(['is_active' => ! $target->isActive()]);

        return $target->fresh() ?? $target;
    }

    public function updateUserRole(User $actor, User $target, string $newRole): User
    {
        if (! in_array($newRole, [User::ROLE_ADMIN, User::ROLE_MEMBER], true)) {
            throw ValidationException::withMessages([
                'role' => 'Papel inválido.',
            ]);
        }

        if ($target->isAdmin() && $newRole !== User::ROLE_ADMIN) {
            if ((int) $actor->id === (int) $target->id) {
                throw ValidationException::withMessages([
                    'role' => 'Você não pode remover seu próprio papel de administrador.',
                ]);
            }

            if ($this->activeAdminsCount() <= 1) {
                throw ValidationException::withMessages([
                    'role' => 'O sistema precisa manter pelo menos um administrador ativo.',
                ]);
            }
        }

        $target->update(['role' => $newRole]);

        return $target->fresh() ?? $target;
    }

    /**
     * @return array{
     *   total_users: int,
     *   active_users: int,
     *   active_admins: int,
     *   pending_invitations: int,
     *   recipes_count: int,
     *   ready_labels_count: int,
     *   draft_labels_count: int
     * }
     */
    public function adminDashboardStats(): array
    {
        return [
            'total_users' => User::query()->count(),
            'active_users' => User::query()->where('is_active', true)->count(),
            'active_admins' => $this->activeAdminsCount(),
            'pending_invitations' => UserInvitation::query()
                ->whereNull('accepted_at')
                ->whereNull('revoked_at')
                ->where('expires_at', '>', now())
                ->count(),
            'recipes_count' => Recipe::query()->count(),
            'ready_labels_count' => DeclaredNutritionCalculation::query()->where('is_label_ready', true)->count(),
            'draft_labels_count' => DeclaredNutritionCalculation::query()->where('is_label_ready', false)->count(),
        ];
    }

    private function activeAdminsCount(): int
    {
        return User::query()
            ->where('role', User::ROLE_ADMIN)
            ->where('is_active', true)
            ->count();
    }
}
