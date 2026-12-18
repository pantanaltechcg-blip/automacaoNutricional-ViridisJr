<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\Food;
use App\Models\FoodNutrient;
use App\Models\Nutrient;
use App\Models\Recipe;
use App\Models\RecipeIngredient;
use App\Models\RecipeNutrientResolutionItem;
use App\Services\RegulatoryBaseSeederService;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class RegulatoryNutrientResolutionTest extends TestCase
{
    use DatabaseTransactions;

    /** @return array{seeded: array{nutrients_created: int, regulatory_profile_id: int, regulatory_declaration_profile_id: int}, nutrients: array<string, Nutrient>, food: Food, recipe: Recipe} */
    private function seedTacoLikeRecipeScenario(): array
    {
        $baseNutrients = [
            ['Energia', 'kcal'],
            ['Carboidrato', 'g'],
            ['Proteína', 'g'],
            ['Lipídeos', 'g'],
            ['Ácidos graxos saturados', 'g'],
            ['Fibra alimentar', 'g'],
            ['Sódio', 'mg'],
        ];

        foreach ($baseNutrients as [$name, $unit]) {
            Nutrient::query()->firstOrCreate(['name' => $name, 'unit' => $unit]);
        }

        $seeded = app(RegulatoryBaseSeederService::class)->seed(includeSupplementaryNutrients: true);

        $nutrients = Nutrient::query()
            ->get()
            ->keyBy(static fn (Nutrient $n): string => "{$n->name}|{$n->unit}")
            ->all();

        // Alimento estilo TACO: sem Açúcares totais, sem Gorduras trans, Fibra = NA, Sódio = TRACE
        $food = Food::query()->create([
            'name' => 'Ingrediente TACO Teste',
            'category' => 'Ovos e derivados',
            'source' => 'TACO',
            'source_code' => 'TACO-TEST-999',
        ]);

        $tacoRows = [
            ['Energia|kcal', FoodNutrient::STATUS_EXACT, '143.00'],
            ['Carboidrato|g', FoodNutrient::STATUS_EXACT, '1.60'],
            ['Proteína|g', FoodNutrient::STATUS_EXACT, '13.00'],
            ['Lipídeos|g', FoodNutrient::STATUS_EXACT, '8.90'],
            ['Ácidos graxos saturados|g', FoodNutrient::STATUS_EXACT, '2.60'],
            ['Fibra alimentar|g', FoodNutrient::STATUS_NA, null],
            ['Sódio|mg', FoodNutrient::STATUS_TRACE, null],
        ];

        foreach ($tacoRows as [$key, $status, $amount]) {
            FoodNutrient::query()->create([
                'food_id' => $food->id,
                'nutrient_id' => $nutrients[$key]->id,
                'status' => $status,
                'amount_value' => $amount,
            ]);
        }

        $recipe = Recipe::query()->create([
            'name' => 'Omelete TACO Teste',
            'yield_value' => '200',
            'yield_unit' => 'g',
            'package_net_value' => '200',
            'package_net_unit' => 'g',
        ]);

        RecipeIngredient::query()->create([
            'recipe_id' => $recipe->id,
            'food_id' => $food->id,
            'position' => 1,
            'quantity' => '200',
            'unit' => 'g',
        ]);

        return compact('seeded', 'nutrients', 'food', 'recipe');
    }

    /** @param array{seeded: array<string, int>, recipe: Recipe} $ctx */
    private function runInitialDeclaredPipeline(array $ctx): array
    {
        $recipe = $ctx['recipe'];
        $seeded = $ctx['seeded'];

        $calc003 = $this->postJson("/api/recipes/{$recipe->id}/nutrition-calculations")
            ->assertCreated()
            ->json('data');

        $portionAuth = $this->postJson("/api/nutrition-calculations/{$calc003['id']}/portion-authorizations", [
            'regulatory_profile_id' => $seeded['regulatory_profile_id'],
            'portion_value' => '50',
            'portion_unit' => 'g',
            'household_measure_mode' => 'PROVIDED',
            'household_measure' => '1 unidade',
            'reference_code' => 'IN75-ANEXO-V',
            'reference_version' => '2020.1',
            'reference_source' => 'ANVISA IN 75/2020 Anexo V',
            'validated_by' => 'Nutricionista CRN-1234',
            'energy_applicabilities' => [
                'ENE-001' => ['status' => 'APPLICABLE'],
                'ENE-002' => ['status' => 'APPLICABLE'],
                'ENE-003' => ['status' => 'APPLICABLE'],
                'ENE-004' => ['status' => 'NOT_APPLICABLE', 'justification' => 'Carboidrato total já contempla fibra.'],
            ],
        ])->assertCreated()->json('data');

        $calc004 = $this->postJson("/api/nutrition-calculations/{$calc003['id']}/serving-daily-value-calculations", [
            'portion' => ['value' => '50', 'unit' => 'g', 'household_measure' => '1 unidade'],
            'portion_authorization_id' => $portionAuth['id'],
            'regulatory_profile_id' => $seeded['regulatory_profile_id'],
        ])->assertCreated()->json('data');

        return $this->postJson("/api/serving-daily-value-calculations/{$calc004['id']}/declared-nutrition-calculations", [
            'regulatory_declaration_profile_id' => $seeded['regulatory_declaration_profile_id'],
        ])->assertCreated()->json('data');
    }

    public function test_taco_recipe_starts_blocked_and_becomes_label_ready_after_authorized_resolutions_and_recalculation(): void
    {
        $ctx = $this->seedTacoLikeRecipeScenario();
        $recipe = $ctx['recipe'];
        $food = $ctx['food'];
        $nutrients = $ctx['nutrients'];

        // 1. Execução inicial fica bloqueada (is_label_ready = false) sem zerar nada silenciosamente
        $initialDeclared = $this->runInitialDeclaredPipeline($ctx);
        $this->assertFalse($initialDeclared['is_label_ready']);
        $this->assertNotEmpty($initialDeclared['label_readiness_causes']);

        // 2. Diagnóstico lista exatamente os 4 nutrientes bloqueantes (MAP-003, MAP-008, MAP-009, MAP-010) e MAP-004 ausente
        $diag = $this->getJson("/api/recipes/{$recipe->id}/regulatory-diagnostics")
            ->assertOk()
            ->json('data');

        $this->assertTrue($diag['can_recalculate_directly']);
        $this->assertSame('MISSING_FORMULATION', $diag['added_sugars']['status']);
        $mapCodes = array_column($diag['pending_nutrients'], 'map_code');
        $this->assertEqualsCanonicalizing(['MAP-003', 'MAP-008', 'MAP-009', 'MAP-010'], $mapCodes);

        // 3. Salva resolução técnica SEM validação ainda -> recálculo continua bloqueado!
        $resStore = $this->postJson("/api/recipes/{$recipe->id}/nutrient-resolutions", [
            'normative_source' => 'ANVISA RDC 429/2020 e IN 75/2020',
            'normative_version' => '2020.1',
            'registered_by' => 'Nutricionista CRN-1234',
            'registered_on' => '2026-11-30',
            'items' => [
                [
                    'position' => 1,
                    'food_id' => $food->id,
                    'nutrient_id' => $nutrients['Açúcares totais|g']->id,
                    'resolution_mode' => 'RESOLVED_EXACT',
                    'resolved_amount_per_100g' => '0.40',
                    'source_type' => 'TECHNICAL_TABLE',
                    'source_name' => 'TBCA USP',
                    'document_reference' => 'TBCA-C001',
                ],
                [
                    'position' => 1,
                    'food_id' => $food->id,
                    'nutrient_id' => $nutrients['Gorduras trans|g']->id,
                    'resolution_mode' => 'RESOLVED_EXACT',
                    'resolved_amount_per_100g' => '0.00',
                    'source_type' => 'TECHNICAL_TABLE',
                    'source_name' => 'TBCA USP',
                    'document_reference' => 'TBCA-C001',
                    'justification' => 'Alimento in natura sem gordura trans industrial.',
                ],
                [
                    'position' => 1,
                    'food_id' => $food->id,
                    'nutrient_id' => $nutrients['Fibra alimentar|g']->id,
                    'resolution_mode' => 'RESOLVED_EXACT',
                    'resolved_amount_per_100g' => '0.00',
                    'source_type' => 'NORMATIVE_REFERENCE',
                    'source_name' => 'Tabela TACO / RDC 429/2020',
                    'document_reference' => 'TACO NA',
                    'justification' => 'Alimento de origem animal sem fibra alimentar (NA na TACO).',
                ],
                [
                    'position' => 1,
                    'food_id' => $food->id,
                    'nutrient_id' => $nutrients['Sódio|mg']->id,
                    'resolution_mode' => 'RESOLVED_EXACT',
                    'resolved_amount_per_100g' => '146.00',
                    'source_type' => 'LAB_REPORT',
                    'source_name' => 'Laudo Laboratorial #2026',
                    'document_reference' => 'LAUDO-991',
                    'justification' => 'Determinação analítica para substituir estado Traço.',
                ],
            ],
        ])->assertCreated()->json('data');

        $versionId = (int) $resStore['versions'][0]['id'];

        // Sem validação autorizada, recalcular ainda mantém is_label_ready = false
        $unvalidatedDeclared = $this->postJson("/api/recipes/{$recipe->id}/recalculate-declared-table")
            ->assertCreated()
            ->json('data');
        $this->assertFalse($unvalidatedDeclared['is_label_ready']);

        // 4. Autoriza validação da resolução técnica + cadastra e autoriza Açúcares Adicionados
        $this->postJson("/api/nutrient-resolution-versions/{$versionId}/validations", [
            'decision_status' => 'AUTHORIZED',
            'normative_source' => 'ANVISA RDC 429/2020 e IN 75/2020',
            'normative_version' => '2020.1',
            'evidence_type' => 'DOCUMENT',
            'evidence_reference' => 'VAL-NR-1',
            'evidence_source' => 'Revisão Técnica',
            'evidence_version' => '2020.1',
            'evidence_scope' => "recipe:{$recipe->id}/nutrient-resolution:v1",
            'validated_by' => 'Nutricionista CRN-1234',
            'validated_on' => '2026-11-30',
        ])->assertCreated();

        $asForm = $this->postJson("/api/recipes/{$recipe->id}/added-sugars-formulations", [
            'normative_source' => 'ANVISA RDC 429/2020 e IN 75/2020',
            'normative_version' => '2020.1',
            'registered_by' => 'Nutricionista CRN-1234',
            'registered_on' => '2026-11-30',
            'ingredients' => [[
                'position' => 1,
                'food_id' => $food->id,
                'ingredient_type' => 'SIMPLE',
                'classification' => 'EXCLUDED_NORMATIVE',
                'exclusion_justification' => 'Ingrediente sem açúcar adicionado.',
                'evidences' => [[
                    'source_type' => 'NORMATIVE_REFERENCE',
                    'source_name' => 'ANVISA RDC 429/2020',
                    'document_reference' => 'RDC 429/2020 Art. 3º',
                    'only_total_sugars_reported' => false,
                    'recorded_by' => 'Nutricionista CRN-1234',
                    'recorded_on' => '2026-11-30',
                ]],
            ]],
        ])->assertCreated()->json('data');

        $asVersionId = (int) $asForm['versions'][0]['id'];
        $this->postJson("/api/added-sugars-formulation-versions/{$asVersionId}/validations", [
            'decision_status' => 'AUTHORIZED',
            'normative_source' => 'ANVISA RDC 429/2020 e IN 75/2020',
            'normative_version' => '2020.1',
            'evidence_type' => 'DOCUMENT',
            'evidence_reference' => 'VAL-AS-1',
            'evidence_source' => 'Revisão Técnica',
            'evidence_version' => '2020.1',
            'evidence_scope' => "recipe:{$recipe->id}/added-sugars-formulation:v1",
            'validated_by' => 'Nutricionista CRN-1234',
            'validated_on' => '2026-11-30',
        ])->assertCreated();

        // 5. Recálculo completo gera tabela 100% apta à rotulagem definitiva!
        $readyDeclared = $this->postJson("/api/recipes/{$recipe->id}/recalculate-declared-table")
            ->assertCreated()
            ->json('data');

        $this->assertTrue(
            $readyDeclared['is_label_ready'],
            'Causas inesperadas: '.json_encode($readyDeclared['label_readiness_causes']),
        );
        $this->assertSame([], $readyDeclared['label_readiness_causes']);

        $components = collect($readyDeclared['components'])->keyBy('map_code');
        // Sódio: 146 mg / 100g -> 73 mg / porção (50g)
        $this->assertSame('146', $components['MAP-010']['reference_100']['declared']['display']);
        $this->assertSame('73', $components['MAP-010']['portion']['declared']['display']);
        // Fibra: 0.0 g (exact zero)
        $this->assertSame('0.0', $components['MAP-009']['portion']['declared']['display']);
        // Gorduras trans: 0.0 g
        $this->assertSame('0.0', $components['MAP-008']['portion']['declared']['display']);
        // Açúcares totais: 0.40 g/100g <= 0.5 -> NSQ = '0'
        $this->assertSame('0', $components['MAP-003']['reference_100']['declared']['display']);

        // 6. TACO original permanece 100% intocado!
        $this->assertDatabaseHas('food_nutrients', [
            'food_id' => $food->id,
            'nutrient_id' => $nutrients['Fibra alimentar|g']->id,
            'status' => FoodNutrient::STATUS_NA,
            'amount_value' => null,
        ]);
        $this->assertDatabaseMissing('food_nutrients', [
            'food_id' => $food->id,
            'nutrient_id' => $nutrients['Gorduras trans|g']->id,
        ]);

        // 7. Configuração padrão preserva "200 g" (sem truncar zeros para "2 g") e limpa vírgulas TACO
        $labelCfg = $this->getJson("/api/declared-nutrition-calculations/{$readyDeclared['id']}/label-configuration")
            ->assertOk()
            ->json('data');
        $this->assertSame('Peso líquido: 200 g', $labelCfg['net_weight_label']);
        $this->assertSame('4', $labelCfg['servings_per_package_text']);

        // 8. PDF definitivo NÃO contém a tarja de rascunho técnico nem rodapé legado "**VD não estabelecido" e usa vírgula decimal PT-BR
        $pdfRes = $this->get("/rotulos/{$readyDeclared['id']}/pdf")->assertOk();
        $pdfRes->assertHeader('Content-Type', 'application/pdf');
        $pdfContent = $pdfRes->getContent();
        $this->assertStringNotContainsString('RASCUNHO', $pdfContent);
        $this->assertStringNotContainsString('VD n', $pdfContent);
        $this->assertStringNotContainsString('(**)', $pdfContent);
        $this->assertStringContainsString('Por', $pdfContent);
        $this->assertStringContainsString('embalagem: 4', $pdfContent);
        $this->assertStringContainsString('(0,0)', $pdfContent);

        // 8. Segunda receita usando o mesmo alimento TACO recebe sugestão opt-in da resolução autorizada!
        $recipe2 = Recipe::query()->create([
            'name' => 'Segunda Receita Com Mesmo Ovo',
            'yield_value' => '100',
            'yield_unit' => 'g',
        ]);
        RecipeIngredient::query()->create([
            'recipe_id' => $recipe2->id,
            'food_id' => $food->id,
            'position' => 1,
            'quantity' => '100',
            'unit' => 'g',
        ]);

        $diag2 = $this->getJson("/api/recipes/{$recipe2->id}/regulatory-diagnostics")
            ->assertOk()
            ->json('data');
        $map010 = collect($diag2['pending_nutrients'])->firstWhere('map_code', 'MAP-010');
        $this->assertNotNull($map010);
        $this->assertSame('146.00', $map010['items'][0]['suggestion']['resolved_amount_per_100g']);
        $this->assertSame('Laudo Laboratorial #2026', $map010['items'][0]['suggestion']['source_name']);

        // 9. Imutabilidade garantida por trigger PostgreSQL nas tabelas históricas
        $itemId = (int) RecipeNutrientResolutionItem::query()->where('resolution_version_id', $versionId)->value('id');
        $this->expectException(QueryException::class);
        DB::table('recipe_nutrient_resolution_items')->where('id', $itemId)->update(['resolved_amount_per_100g' => '99.00']);
    }

    public function test_rejects_overwriting_exact_taco_nutrient_or_missing_justification_for_qualitative_status(): void
    {
        $ctx = $this->seedTacoLikeRecipeScenario();
        $recipe = $ctx['recipe'];
        $food = $ctx['food'];
        $nutrients = $ctx['nutrients'];

        // Tentativa de sobrescrever Proteína (já EXACT na TACO) é rejeitada
        $this->postJson("/api/recipes/{$recipe->id}/nutrient-resolutions", [
            'normative_source' => 'ANVISA RDC 429/2020 e IN 75/2020',
            'normative_version' => '2020.1',
            'registered_by' => 'Nutricionista',
            'registered_on' => '2026-11-30',
            'items' => [[
                'position' => 1,
                'food_id' => $food->id,
                'nutrient_id' => $nutrients['Proteína|g']->id,
                'resolution_mode' => 'RESOLVED_EXACT',
                'resolved_amount_per_100g' => '20.00',
                'source_type' => 'LAB_REPORT',
                'source_name' => 'Lab',
                'document_reference' => 'Ref-1',
            ]],
        ])->assertStatus(422)->assertJsonValidationErrors(['items.0.nutrient_id']);

        // Tentativa de resolver Fibra (NA) sem justificativa técnica é rejeitada
        $this->postJson("/api/recipes/{$recipe->id}/nutrient-resolutions", [
            'normative_source' => 'ANVISA RDC 429/2020 e IN 75/2020',
            'normative_version' => '2020.1',
            'registered_by' => 'Nutricionista',
            'registered_on' => '2026-11-30',
            'items' => [[
                'position' => 1,
                'food_id' => $food->id,
                'nutrient_id' => $nutrients['Fibra alimentar|g']->id,
                'resolution_mode' => 'RESOLVED_EXACT',
                'resolved_amount_per_100g' => '0.00',
                'source_type' => 'NORMATIVE_REFERENCE',
                'source_name' => 'TACO',
                'document_reference' => 'TACO NA',
            ]],
        ])->assertStatus(422)->assertJsonValidationErrors(['items.0.justification']);
    }
}
