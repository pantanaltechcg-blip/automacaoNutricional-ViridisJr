<?php

declare(strict_types=1);

namespace Tests\Feature\Frontend;

use App\Models\Food;
use App\Models\Recipe;
use App\Models\RecipeIngredient;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

class RegulatoryPendingScreenTest extends TestCase
{
    use DatabaseTransactions;

    public function test_regulatory_pending_screen_renders_for_recipe(): void
    {
        $food = Food::query()->create([
            'name' => 'Farinha TACO Tela',
            'source' => 'TACO',
            'source_code' => 'TACO-SCR-1',
        ]);

        $recipe = Recipe::query()->create([
            'name' => 'Bolo de Milho Tela',
            'yield_value' => '500',
            'yield_unit' => 'g',
        ]);

        RecipeIngredient::query()->create([
            'recipe_id' => $recipe->id,
            'food_id' => $food->id,
            'position' => 1,
            'quantity' => '500',
            'unit' => 'g',
        ]);

        $this->get("/receitas/{$recipe->id}/pendencias-regulatorias")
            ->assertOk()
            ->assertSee('Resolução de Pendências Regulatórias')
            ->assertSee('Bolo de Milho Tela')
            ->assertSee('Motivo da revisão (opcional)')
            ->assertDontSee('(opcional na v1)')
            ->assertSee('data-page="regulatory-pending"', false);

        $this->get("/receitas/{$recipe->id}/acucares-adicionados")
            ->assertOk()
            ->assertSee('Motivo da revisão (opcional)')
            ->assertDontSee('(opcional na v1)');

        $this->get("/receitas/{$recipe->id}/tabela")
            ->assertOk()
            ->assertSee("/receitas/{$recipe->id}/pendencias-regulatorias", false);
    }
}
