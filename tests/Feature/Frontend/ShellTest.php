<?php

declare(strict_types=1);

namespace Tests\Feature\Frontend;

use Tests\TestCase;

class ShellTest extends TestCase
{
    public function test_welcome_route_redirects_authenticated_user_to_recipes(): void
    {
        $this->get('/')->assertRedirect(route('recipes.index'));
    }

    public function test_recipe_screen_renders_prototype_shell_with_labels_navigation_and_disabled_later_steps(): void
    {
        $response = $this->get('/receitas/nova');

        $response->assertStatus(200);
        $response->assertSee('Rótulo', false);
        $response->assertSee('Nutri', false);
        $response->assertSee('Receitas');
        $response->assertSee('Rótulos');
        $response->assertSee('href="'.route('labels.index').'"', false);
        $response->assertDontSee('Configurações');
        $response->assertSee('Tabela nutricional');
        $response->assertSee('Rótulo em PDF');
        $response->assertSee('aria-disabled="true"', false);
        $response->assertDontSee('Feature 003');
        $response->assertDontSee('Feature 004');
        $response->assertDontSee('Feature 005');
    }

    public function test_validation_messages_are_in_brazilian_portuguese(): void
    {
        $this->assertSame('pt_BR', config('app.locale'));

        $this->postJson('/api/recipes', [])
            ->assertUnprocessable()
            ->assertJsonPath('errors.name.0', 'O campo nome da receita é obrigatório.');
    }
}
