<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\User;
use App\Models\UserInvitation;
use App\Services\UserAccessService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class AuthAndAdminAccessTest extends TestCase
{
    use DatabaseTransactions;

    protected bool $authenticateByDefault = false;

    private function clearAllUsers(): void
    {
        DB::table('user_invitations')->delete();
        DB::table('users')->delete();
    }

    public function test_first_user_bootstrap_creates_admin_and_closes_public_registration(): void
    {
        $this->clearAllUsers();

        // Sem usuários, / e /login redirecionam para /primeiro-acesso
        $this->get('/')->assertRedirect(route('setup.show'));
        $this->get('/login')->assertRedirect(route('setup.show'));
        $this->get('/primeiro-acesso')->assertOk()->assertSee('Criar conta do primeiro administrador');

        // Endpoints protegidos negam acesso a anônimos (302 web / 401 API)
        $this->get('/receitas')->assertRedirect(route('setup.show'));
        $this->getJson('/api/recipes')->assertUnauthorized();
        $this->getJson('/api/foods?q=leite')->assertUnauthorized();
        $this->postJson('/api/recipes', [])->assertUnauthorized();

        // Primeiro usuário cria conta como ADMIN
        $this->post('/primeiro-acesso', [
            'name' => 'Ana Diretora',
            'email' => 'ana@viridis.org.br',
            'password' => 'SenhaForte123',
            'password_confirmation' => 'SenhaForte123',
        ])->assertRedirect(route('admin.dashboard'));

        $this->assertAuthenticated();
        $admin = User::query()->where('email', 'ana@viridis.org.br')->firstOrFail();
        $this->assertSame(User::ROLE_ADMIN, $admin->role);
        $this->assertTrue($admin->isActive());

        // Sair da conta
        $this->post('/logout')->assertRedirect(route('login'));
        $this->assertGuest();

        // Após existir 1 usuário, /primeiro-acesso fica bloqueado permanentemente
        $this->get('/primeiro-acesso')->assertRedirect(route('login'));
        $this->post('/primeiro-acesso', [
            'name' => 'Intruso',
            'email' => 'intruso@example.com',
            'password' => 'SenhaForte123',
            'password_confirmation' => 'SenhaForte123',
        ])->assertForbidden();
        $this->assertDatabaseMissing('users', ['email' => 'intruso@example.com']);

        // Login com credenciais válidas funciona e libera web + API
        $this->post('/login', [
            'email' => 'ana@viridis.org.br',
            'password' => 'SenhaForte123',
        ])->assertRedirect(route('recipes.index'));

        $this->get('/receitas')->assertOk();
        $this->getJson('/api/recipes')->assertOk();
        $this->get('/admin')->assertOk()->assertSee('Painel Administrativo');
    }

    public function test_admin_can_issue_invite_link_and_member_cannot_access_admin_panel(): void
    {
        $this->clearAllUsers();

        $admin = User::factory()->admin()->create([
            'name' => 'Admin Chefe',
            'email' => 'chefe@viridis.org.br',
        ]);

        // Admin cria convite pelo painel administrativo
        $this->actingAs($admin)
            ->post('/admin/convites', [
                'email' => 'consultor@viridis.org.br',
                'role' => User::ROLE_MEMBER,
                'expires_in_days' => 7,
            ])
            ->assertRedirect(route('admin.dashboard'))
            ->assertSessionHas('generated_invite');

        $inviteData = session('generated_invite');
        $this->assertIsArray($inviteData);
        $this->assertSame('consultor@viridis.org.br', $inviteData['email']);
        $token = basename(parse_url($inviteData['url'], PHP_URL_PATH));

        // Logout do admin e aceite do convite pelo convidado
        $this->post('/logout')->assertRedirect(route('login'));

        $this->get("/convites/{$token}")
            ->assertOk()
            ->assertSee('consultor@viridis.org.br');

        $this->post("/convites/{$token}", [
            'name' => 'João Consultor',
            'password' => 'SenhaConsultor99',
            'password_confirmation' => 'SenhaConsultor99',
        ])->assertRedirect(route('recipes.index'));

        $member = User::query()->where('email', 'consultor@viridis.org.br')->firstOrFail();
        $this->assertSame(User::ROLE_MEMBER, $member->role);
        $this->assertSame($admin->id, $member->invited_by_user_id);

        // Membro consegue acessar receitas e API, mas NÃO o painel administrativo (403)
        $this->get('/receitas')->assertOk();
        $this->getJson('/api/recipes')->assertOk();
        $this->get('/admin')->assertForbidden();
        $this->post('/admin/convites', [
            'email' => 'outro@viridis.org.br',
            'role' => User::ROLE_MEMBER,
            'expires_in_days' => 7,
        ])->assertForbidden();

        // Mesmo link de convite NÃO pode ser reutilizado
        $this->post('/logout');
        $this->get("/convites/{$token}")->assertOk()->assertSee('Link de convite indisponível');
        $this->post("/convites/{$token}", [
            'name' => 'Reuso',
            'password' => 'SenhaQualquer99',
            'password_confirmation' => 'SenhaQualquer99',
        ])->assertSessionHasErrors('token');
    }

    public function test_revoked_invitation_and_deactivated_user_are_blocked(): void
    {
        $this->clearAllUsers();

        $admin = User::factory()->admin()->create();
        $member = User::factory()->create(['is_active' => true]);

        $accessService = app(UserAccessService::class);
        $created = $accessService->createInvitation($admin, 'revogado@viridis.org.br', User::ROLE_MEMBER, 7);

        // Revoga convite
        $this->actingAs($admin)
            ->post("/admin/convites/{$created['invitation']->id}/revogar")
            ->assertRedirect(route('admin.dashboard'));

        $this->assertSame(UserInvitation::STATUS_REVOKED, $created['invitation']->fresh()->status());

        // Desativa membro e protege contra auto-desativação do último admin
        $this->actingAs($admin)
            ->patch("/admin/usuarios/{$member->id}/status")
            ->assertRedirect(route('admin.dashboard'));
        $this->assertFalse($member->fresh()->isActive());

        $this->actingAs($admin)
            ->patch("/admin/usuarios/{$admin->id}/status")
            ->assertSessionHasErrors('user');
        $this->assertTrue($admin->fresh()->isActive());

        // Usuário desativado é bloqueado em web e API (403)
        $member->refresh();
        $this->actingAs($member)->getJson('/api/recipes')->assertForbidden();
        $this->actingAs($member)->get('/receitas')->assertRedirect(route('login'));
    }
}
