<?php

declare(strict_types=1);

namespace Tests\Feature\Frontend;

use App\Models\DeclaredNutritionCalculation;
use App\Models\DeclaredNutritionComponent;
use App\Models\DeclaredNutritionPercentage;
use App\Models\LabelConfiguration;
use App\Models\NutritionCalculation;
use App\Models\Recipe;
use App\Models\ServingDailyValueCalculation;
use App\Services\LabelExecutionListingService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Pagination\LengthAwarePaginator;
use Tests\TestCase;

class LabelIndexScreenTest extends TestCase
{
    use DatabaseTransactions;

    public function test_shows_an_empty_state_without_creating_declared_calculations(): void
    {
        $initialCount = DeclaredNutritionCalculation::query()->count();
        $this->mock(LabelExecutionListingService::class)
            ->shouldReceive('paginate')
            ->once()
            ->andReturn(new LengthAwarePaginator([], 0, 25));

        $response = $this->get('/rotulos');

        $response->assertOk();
        $response->assertSee('Nenhuma execução de rótulo disponível');
        $response->assertDontSee('Feature 005');
        $response->assertDontSee('Resultado de demonstração');
        $this->assertSame($initialCount, DeclaredNutritionCalculation::query()->count());
    }

    public function test_lists_saved_labels_with_recipe_name_preview_and_humanized_pending_summary(): void
    {
        $older = $this->createDeclaredCalculation(false, '2026-11-25 10:00:00', 'Bolo de Cenoura Integral');
        $older->causes()->create([
            'scope' => 'LABEL_READINESS',
            'scope_key' => 'REQ-CARB',
            'category' => 'REGULATORY_BLOCK',
            'code' => 'REQUIRED_COMPONENT_UNAVAILABLE',
            'detail' => 'MAP-002 indisponível ou incompleto em 100 g/100 ml ou porção.',
        ]);
        $older->causes()->create([
            'scope' => 'LABEL_READINESS',
            'scope_key' => 'REQ-CARB-VD',
            'category' => 'REGULATORY_BLOCK',
            'code' => 'REQUIRED_VD_UNAVAILABLE',
            'detail' => 'VDR-002 indisponível para declaração.',
        ]);
        $older->causes()->create([
            'scope' => 'COMPONENT_REFERENCE_100',
            'scope_key' => 'MAP-002',
            'category' => 'QUALITATIVE_STATE_BLOCK',
            'code' => 'QUALITATIVE_STATE_PRESENT',
            'detail' => null,
        ]);

        $newer = $this->createDeclaredCalculation(true, '2026-11-26 10:00:00', 'Granola Artesanal', [
            'reference_100_declared_energy_string' => '420',
            'reference_100_energy_unit' => 'kcal',
            'reference_100_energy_availability' => 'AVAILABLE',
            'portion_declared_energy_string' => '210',
            'portion_energy_unit' => 'kcal',
            'portion_energy_availability' => 'AVAILABLE',
        ]);
        DeclaredNutritionComponent::query()->create([
            'declared_nutrition_calculation_id' => $newer->id,
            'map_code' => 'MAP-002',
            'component_name' => 'Carboidratos',
            'map_technical_status' => 'AUTHORIZED',
            'regulatory_unit' => 'g',
            'conversion_status' => 'NOT_REQUIRED',
            'source_is_complete' => true,
            'source_has_missing_relation' => false,
            'reference_100_declared_string' => '52',
            'reference_100_is_exact_zero' => false,
            'reference_100_nsq_applied' => false,
            'reference_100_is_complete' => true,
            'reference_100_availability' => 'AVAILABLE',
            'portion_declared_string' => '26',
            'portion_is_exact_zero' => false,
            'portion_nsq_applied' => false,
            'portion_is_complete' => true,
            'portion_availability' => 'AVAILABLE',
        ]);
        DeclaredNutritionPercentage::query()->create([
            'declared_nutrition_calculation_id' => $newer->id,
            'vdr_code' => 'VDR-002',
            'component_name' => 'Carboidratos',
            'map_code' => 'MAP-002',
            'vdr_technical_status' => 'AUTHORIZED',
            'source_derived_availability' => 'AVAILABLE',
            'declared_percentage_string' => '9',
            'is_complete' => true,
            'availability' => 'AVAILABLE',
        ]);
        LabelConfiguration::query()->create([
            'declared_nutrition_calculation_id' => $newer->id,
            'product_name' => 'Granola Crocante Viridis',
            'ingredients_list' => 'Aveia em flocos, mel, castanha-do-pará.',
            'allergens_notice' => 'ALÉRGICOS: CONTÉM AVEIA E CASTANHA-DO-PARÁ.',
            'net_weight_label' => 'Peso líquido: 400 g',
            'servings_per_package_text' => '8',
            'layout_model' => LabelConfiguration::LAYOUT_VERTICAL,
            'font_size_pt' => 10,
            'label_width_cm' => '10.00',
            'label_height_cm' => '15.00',
            'file_name' => 'granola-crocante.pdf',
        ]);
        $newer->causes()->create([
            'scope' => 'COMPONENT_REFERENCE_100',
            'scope_key' => 'MAP-003',
            'category' => 'INCOMPLETE_NUTRITION',
            'code' => 'INCOMPLETE_SOURCE_VALUE',
            'detail' => null,
        ]);

        $response = $this->get('/rotulos');

        $response->assertOk();
        $response->assertSee('Granola Crocante Viridis');
        $response->assertSee('Granola Artesanal');
        $response->assertSee('Bolo de Cenoura Integral');
        $response->assertSee('INFORMAÇÃO NUTRICIONAL');
        $response->assertSee('420 kcal');
        $response->assertSee('210 kcal');
        $response->assertSee('52 g');
        $response->assertSee('26 g');
        $response->assertSee('9%');
        $response->assertSee('Aveia em flocos, mel, castanha-do-pará.');
        $response->assertSee('ALÉRGICOS: CONTÉM AVEIA E CASTANHA-DO-PARÁ.');
        $response->assertSee('Apto para rotulagem');
        $response->assertSee('Rascunho técnico');
        $response->assertSee('Nutrientes pendentes (1)');
        $response->assertSee('Carboidratos');
        $response->assertDontSee('QUALITATIVE_STATE_PRESENT');
        $response->assertDontSee('INCOMPLETE_SOURCE_VALUE');
        $response->assertDontSee('MAP-002');
        $response->assertDontSee('VDR-002');
        $this->assertLessThan(
            strpos($response->getContent(), 'Bolo de Cenoura Integral'),
            strpos($response->getContent(), 'Granola Crocante Viridis'),
        );
        $response->assertSee(route('labels.assembly', ['declaredNutritionCalculation' => $older->id]));
        $response->assertSee(route('recipes.regulatory-pending', ['recipe' => $older->source_recipe_id]));
    }

    public function test_paginates_calculations_and_links_only_to_existing_executions(): void
    {
        $calculations = [];

        for ($index = 1; $index <= 26; $index++) {
            $calculations[] = $this->createDeclaredCalculation(
                false,
                sprintf('2026-11-%02d 10:00:00', $index),
                sprintf('Receita Paginada %02d', $index),
            );
        }

        $firstPage = $this->get('/rotulos');
        $firstPage->assertOk();
        $firstPage->assertSee('Receita Paginada 26');
        $firstPage->assertDontSee('Receita Paginada 01');
        $firstPage->assertSee('page=2');

        $secondPage = $this->get('/rotulos?page=2');
        $secondPage->assertOk();
        $secondPage->assertSee('Receita Paginada 01');

        $this->get('/rotulos/'.$calculations[25]->id.'/montagem')->assertOk();
        $this->get('/rotulos/999999/montagem')->assertNotFound();
    }

    public function test_navigation_links_to_labels_and_does_not_offer_settings(): void
    {
        $response = $this->get('/rotulos');

        $response->assertOk();
        $response->assertSee('href="'.route('labels.index').'"', false);
        $response->assertDontSee('Configurações');
    }

    public function test_hides_internal_feature_references_in_persisted_causes(): void
    {
        $calculation = $this->createDeclaredCalculation(false, '2026-11-26 10:00:00', 'Pão de Queijo');
        $calculation->causes()->create([
            'scope' => 'LABEL_READINESS',
            'scope_key' => 'LABEL_READINESS',
            'category' => 'REGULATORY_BLOCK',
            'code' => 'DECLARATION_UNAVAILABLE',
            'detail' => 'Feature 005 aguarda referências regulatórias.',
        ]);

        $response = $this->get('/rotulos');

        $response->assertOk();
        $response->assertDontSee('Feature 005');
        $response->assertSee('etapa aguarda referências regulatórias.');
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    private function createDeclaredCalculation(
        bool $isLabelReady,
        string $createdAt,
        string $recipeName = 'Receita Padrão',
        array $overrides = [],
    ): DeclaredNutritionCalculation {
        $recipe = Recipe::factory()->create([
            'name' => $recipeName,
            'yield_value' => '400',
            'yield_unit' => 'g',
        ]);

        $sourceCalculation = NutritionCalculation::query()->create([
            'recipe_id' => $recipe->id,
            'yield_value' => '400',
            'yield_unit' => 'g',
        ]);

        $servingCalculation = ServingDailyValueCalculation::query()->create([
            'nutrition_calculation_id' => $sourceCalculation->id,
            'source_recipe_id' => $recipe->id,
            'source_rules_version' => NutritionCalculation::RULES_VERSION,
            'source_yield_value' => '400',
            'source_yield_unit' => 'g',
            'portion_value' => '50',
            'portion_unit' => 'g',
            'household_measure_mode' => 'PROVIDED',
            'household_measure' => '1 porção',
            'portion_reference_code' => 'REF-TEST',
            'portion_reference_version' => '1.0',
            'portion_reference_source' => 'TEST',
            'portion_reference_technical_status' => 'AUTHORIZED',
            'portion_evidence_reference' => 'EV-TEST',
            'portion_evidence_source' => 'TEST',
            'portion_evidence_version' => '1.0',
            'portion_evidence_scope' => 'test fixture',
            'portion_evidence_kind' => 'TEST_FIXTURE',
            'portion_validated_by' => 'test',
            'portion_validated_on' => '2026-11-26',
            'regulatory_profile_code' => 'PROFILE-TEST',
            'regulatory_profile_version' => '1.0',
            'regulatory_profile_title' => 'Perfil de teste',
            'regulatory_profile_status' => 'BLOCKED',
            'regulatory_profile_normative_source' => 'Test fixture',
            'regulatory_profile_normative_version' => 'test',
            'regulatory_profile_consulted_on' => '2026-11-26',
        ]);

        return DeclaredNutritionCalculation::query()->create([
            'serving_daily_value_calculation_id' => $servingCalculation->id,
            'source_nutrition_calculation_id' => $sourceCalculation->id,
            'source_recipe_id' => $recipe->id,
            'source_003_rules_version' => NutritionCalculation::RULES_VERSION,
            'source_004_rules_version' => ServingDailyValueCalculation::RULES_VERSION,
            'source_yield_value' => '400',
            'source_yield_unit' => 'g',
            'portion_value' => '50',
            'portion_unit' => 'g',
            'household_measure_mode' => 'PROVIDED',
            'household_measure' => '1 porção',
            'portion_reference_technical_status' => 'AUTHORIZED',
            'portion_evidence_reference' => 'EV-TEST',
            'portion_evidence_source' => 'TEST',
            'portion_evidence_version' => '1.0',
            'portion_evidence_scope' => 'test fixture',
            'portion_evidence_kind' => 'TEST_FIXTURE',
            'portion_validated_by' => 'test',
            'portion_validated_on' => '2026-11-26',
            'regulatory_profile_code' => 'PROFILE-TEST',
            'regulatory_profile_version' => '1.0',
            'regulatory_profile_status' => 'BLOCKED',
            'regulatory_profile_normative_source' => 'Test fixture',
            'regulatory_profile_normative_version' => 'test',
            'declaration_profile_code' => 'DECLARATION-TEST',
            'declaration_profile_version' => '1.0',
            'declaration_profile_title' => 'Declaração de teste',
            'declaration_profile_status' => 'BLOCKED',
            'declaration_profile_normative_source' => 'Test fixture',
            'declaration_profile_normative_version' => 'test',
            'declaration_profile_consulted_on' => '2026-11-26',
            'reference_100_energy_availability' => 'UNAVAILABLE',
            'portion_energy_availability' => 'UNAVAILABLE',
            'is_label_ready' => $isLabelReady,
            'created_at' => $createdAt,
            ...$overrides,
        ]);
    }
}
