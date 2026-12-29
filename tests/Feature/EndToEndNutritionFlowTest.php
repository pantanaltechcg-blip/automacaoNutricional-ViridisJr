<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\Nutrient;
use App\Services\RegulatoryBaseSeederService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

class EndToEndNutritionFlowTest extends TestCase
{
    use DatabaseTransactions;

    public function test_complete_anvisa_rdc429_flow_from_recipe_to_declared_table_and_pdf(): void
    {
        // 1. Garante nutrientes base TACO necessários + nutrientes complementares e perfis ANVISA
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

        // 2. Consulta referências regulatórias via API
        $refsResponse = $this->getJson('/api/regulatory-references')->assertOk();
        $this->assertNotEmpty($refsResponse->json('data'));
        $pair = collect($refsResponse->json('data'))
            ->first(fn (array $item): bool => $item['regulatory_profile']['id'] === $seeded['regulatory_profile_id']);
        $this->assertNotNull($pair);
        $this->assertSame($seeded['regulatory_declaration_profile_id'], $pair['declaration_profile']['id']);

        // 3. Cadastra ingrediente manual completo (incluindo Açúcares totais e Gorduras trans!)
        $nutrientsByKey = Nutrient::query()
            ->get(['id', 'name', 'unit'])
            ->keyBy(static fn (Nutrient $n): string => "{$n->name}|{$n->unit}");

        $foodRes = $this->postJson('/api/manual-foods', [
            'name' => 'Farinha Integral Especial',
            'source' => 'Ficha Técnica Fornecedor',
            'source_code' => 'E2E-FAR-01',
            'reference_unit' => 'g',
            'evidence_reference' => 'Laudo #2026-01',
            'evidence_source' => 'Fornecedor X',
            'registered_by' => 'Nutricionista CRN-1234',
            'registered_on' => '2026-11-30',
            'nutrients' => [
                ['nutrient_id' => $nutrientsByKey['Energia|kcal']->id, 'status' => 'EXACT', 'amount_value' => '350.00'],
                ['nutrient_id' => $nutrientsByKey['Carboidrato|g']->id, 'status' => 'EXACT', 'amount_value' => '60.00'],
                ['nutrient_id' => $nutrientsByKey['Açúcares totais|g']->id, 'status' => 'EXACT', 'amount_value' => '4.00'],
                ['nutrient_id' => $nutrientsByKey['Proteína|g']->id, 'status' => 'EXACT', 'amount_value' => '12.00'],
                ['nutrient_id' => $nutrientsByKey['Lipídeos|g']->id, 'status' => 'EXACT', 'amount_value' => '5.00'],
                ['nutrient_id' => $nutrientsByKey['Ácidos graxos saturados|g']->id, 'status' => 'EXACT', 'amount_value' => '1.00'],
                ['nutrient_id' => $nutrientsByKey['Gorduras trans|g']->id, 'status' => 'EXACT', 'amount_value' => '0.00'],
                ['nutrient_id' => $nutrientsByKey['Fibra alimentar|g']->id, 'status' => 'EXACT', 'amount_value' => '8.00'],
                ['nutrient_id' => $nutrientsByKey['Sódio|mg']->id, 'status' => 'EXACT', 'amount_value' => '200.00'],
            ],
        ])->assertCreated();

        $foodId = (int) $foodRes->json('data.id');

        // 4. Cria receita com embalagem (400 g) e verifica listagem
        $recipeRes = $this->postJson('/api/recipes', [
            'name' => 'Pão Integral E2E',
            'yield_value' => '400',
            'yield_unit' => 'g',
            'package_net_value' => '400',
            'package_net_unit' => 'g',
            'ingredients' => [
                ['food_id' => $foodId, 'quantity' => '400', 'unit' => 'g', 'position' => 1],
            ],
        ])->assertSuccessful();

        $recipeId = (int) $recipeRes->json('data.id');
        $this->assertSame('400', $recipeRes->json('data.package_net_value'));
        $this->assertSame('g', $recipeRes->json('data.package_net_unit'));

        $this->getJson('/api/recipes')->assertOk()->assertJsonFragment(['id' => $recipeId, 'name' => 'Pão Integral E2E']);
        $this->get('/receitas')->assertOk()->assertSee('Pão Integral E2E');

        // 5. Cadastra e valida formulação de açúcares adicionados (0 g adicionado, excluído normativamente)
        $formRes = $this->postJson("/api/recipes/{$recipeId}/added-sugars-formulations", [
            'normative_source' => 'ANVISA RDC 429/2020 e IN 75/2020',
            'normative_version' => '2020.1',
            'registered_by' => 'Nutricionista CRN-1234',
            'registered_on' => '2026-11-30',
            'ingredients' => [[
                'position' => 1,
                'food_id' => $foodId,
                'ingredient_type' => 'SIMPLE',
                'classification' => 'EXCLUDED_NORMATIVE',
                'exclusion_justification' => 'Farinha integral sem açúcares adicionados.',
                'evidences' => [[
                    'source_type' => 'MANUFACTURER_SPEC',
                    'source_name' => 'Fornecedor X',
                    'document_reference' => 'Laudo #2026-01',
                    'only_total_sugars_reported' => false,
                    'recorded_by' => 'Nutricionista CRN-1234',
                    'recorded_on' => '2026-11-30',
                ]],
            ]],
        ])->assertCreated();

        $versionId = (int) $formRes->json('data.versions.0.id');

        $this->postJson("/api/added-sugars-formulation-versions/{$versionId}/validations", [
            'decision_status' => 'AUTHORIZED',
            'normative_source' => 'ANVISA RDC 429/2020 e IN 75/2020',
            'normative_version' => '2020.1',
            'evidence_type' => 'DOCUMENT',
            'evidence_reference' => 'VAL-E2E-1',
            'evidence_source' => 'Revisão Técnica',
            'evidence_version' => '2020.1',
            'evidence_scope' => "recipe:{$recipeId}/added-sugars-formulation:v1",
            'validated_by' => 'Nutricionista CRN-1234',
            'validated_on' => '2026-11-30',
        ])->assertCreated();

        // 6. Cálculo base (003) + avaliação de açúcares adicionados + autorização de porção
        $calc003Res = $this->postJson("/api/recipes/{$recipeId}/nutrition-calculations")->assertCreated();
        $calc003Id = (int) $calc003Res->json('data.id');

        $addedEvalRes = $this->postJson("/api/nutrition-calculations/{$calc003Id}/added-sugars-evaluations", [
            'formulation_version_id' => $versionId,
        ])->assertCreated();
        $addedEvalId = (int) $addedEvalRes->json('data.id');

        $portionAuthRes = $this->postJson("/api/nutrition-calculations/{$calc003Id}/portion-authorizations", [
            'regulatory_profile_id' => $seeded['regulatory_profile_id'],
            'portion_value' => '50',
            'portion_unit' => 'g',
            'household_measure_mode' => 'PROVIDED',
            'household_measure' => '1 fatia',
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
        ])->assertCreated();

        $portionAuthId = (int) $portionAuthRes->json('data.id');

        // 7. Cálculo por porção e %VD (004)
        $calc004Res = $this->postJson("/api/nutrition-calculations/{$calc003Id}/serving-daily-value-calculations", [
            'portion' => [
                'value' => '50',
                'unit' => 'g',
                'household_measure' => '1 fatia',
            ],
            'portion_authorization_id' => $portionAuthId,
            'regulatory_profile_id' => $seeded['regulatory_profile_id'],
            'added_sugars_evaluation_id' => $addedEvalId,
        ])->assertCreated();

        $calc004Id = (int) $calc004Res->json('data.id');

        // 8. Declaração nutricional final (005)
        $calc005Res = $this->postJson("/api/serving-daily-value-calculations/{$calc004Id}/declared-nutrition-calculations", [
            'regulatory_declaration_profile_id' => $seeded['regulatory_declaration_profile_id'],
        ])->assertCreated();

        $declared = $calc005Res->json('data');
        $declaredId = (int) $declared['id'];

        $this->assertTrue($declared['is_label_ready'], 'Causas inesperadas: '.json_encode($declared['label_readiness_causes']));

        // Carboidratos: 60 g/100g -> 30 g/porção (50g); Proteínas: 12 g/100g -> 6.0 g/porção; Gorduras: 5.0 g/100g -> 2.5 g/porção
        // Energia 100g recalculada: 60*4 + 12*4 + 5*9 = 240 + 48 + 45 = 333 kcal
        // Energia porção recalculada: 30*4 + 6*4 + 2.5*9 = 120 + 24 + 22.5 = 166.5 -> HALF_UP = 167 kcal
        $this->assertSame('333', $declared['energy']['reference_100']['declared']['display']);
        $this->assertSame('167', $declared['energy']['portion']['declared']['display']);

        $components = collect($declared['components'])->keyBy('map_code');
        $this->assertSame('60', $components['MAP-002']['reference_100']['declared']['display']);
        $this->assertSame('30', $components['MAP-002']['portion']['declared']['display']);
        $this->assertSame('0.0', $components['MAP-004']['portion']['declared']['display']);
        $this->assertSame('100', $components['MAP-010']['portion']['declared']['display']);

        $dailyValues = collect($declared['daily_values'])->keyBy('vdr_code');
        // VDR-001 Energia: 167 / 2000 * 100 = 8.35 -> 8%
        $this->assertSame('8', $dailyValues['VDR-001']['declared_percentage']['display']);
        // VDR-002 Carboidratos: 30 / 300 * 100 = 10%
        $this->assertSame('10', $dailyValues['VDR-002']['declared_percentage']['display']);
        // VDR-003 Açúcares totais: NO_NORMATIVE_VDR
        $this->assertSame('NO_NORMATIVE_VDR', $dailyValues['VDR-003']['availability']);

        // 9. Telas web (Tabela, Açúcares Adicionados, Montagem) e configuração do rótulo
        $this->get("/receitas/{$recipeId}/tabela")->assertOk()->assertSee('Pão Integral E2E');
        $this->get("/receitas/{$recipeId}/acucares-adicionados")->assertOk()->assertSee('Formulação de Açúcares Adicionados');
        $this->get("/rotulos/{$declaredId}/montagem")->assertOk()->assertSee('Pão Integral E2E');

        $this->putJson("/api/declared-nutrition-calculations/{$declaredId}/label-configuration", [
            'product_name' => 'Pão Integral Artesanal',
            'ingredients_list' => 'Farinha Integral Especial.',
            'allergens_notice' => 'ALÉRGICOS: CONTÉM TRIGO. CONTÉM GLÚTEN.',
            'batch_code' => 'L2026-09',
            'expiry_date' => '30/12/2027',
            'net_weight_label' => 'Peso líquido: 400 g',
            'manufacturer_contact' => 'SAC: contato@empresa.com.br',
            'servings_per_package_text' => '8',
            'layout_model' => 'VERTICAL',
            'font_size_pt' => 10,
            'label_width_cm' => 10,
            'label_height_cm' => 15,
            'file_name' => 'pao-integral.pdf',
        ])->assertOk()
            ->assertJsonPath('data.product_name', 'Pão Integral Artesanal')
            ->assertJsonPath('data.sale_denomination', '')
            ->assertJsonPath('data.legal_name', '')
            ->assertJsonPath('data.taxpayer_document', '')
            ->assertJsonPath('data.business_address', '')
            ->assertJsonPath('data.conservation_instructions', '')
            ->assertJsonPath('data.transparent_nutrition_table', false);

        $labelFields = [
            'sale_denomination' => 'Biscoito integral',
            'legal_name' => 'EMPRESA DE TESTE LTDA',
            'taxpayer_document' => '00.000.000/0001-00',
            'business_address' => 'Rua dos Testes, 123 - Campo Grande/MS',
            'conservation_instructions' => 'Conservar em local seco e arejado.',
            'transparent_nutrition_table' => false,
        ];
        $labelConfiguration = [
            'product_name' => 'Pão Integral Artesanal',
            'ingredients_list' => 'Farinha de trigo enriquecida, açúcar, manteiga, cacau em pó, leite em pó, fermento químico e sal.',
            'allergens_notice' => 'ALÉRGICOS: CONTÉM TRIGO, LEITE E SOJA. PODE CONTER AMENDOIM, AVELÃS E CASTANHA-DE-CAJU.',
            'batch_code' => 'L2026-09',
            'expiry_date' => '30/12/2027',
            'net_weight_label' => 'Peso líquido: 400 g',
            'manufacturer_contact' => 'SAC: contato@empresa.com.br',
            'servings_per_package_text' => '8',
            'layout_model' => 'VERTICAL',
            'font_size_pt' => 10,
            'label_width_cm' => 10,
            'label_height_cm' => 15,
            'file_name' => 'pao-integral.pdf',
        ];
        $this->putJson("/api/declared-nutrition-calculations/{$declaredId}/label-configuration", [
            ...$labelConfiguration,
            ...$labelFields,
        ])->assertOk()
            ->assertJsonPath('data.sale_denomination', 'Biscoito integral')
            ->assertJsonPath('data.legal_name', 'EMPRESA DE TESTE LTDA')
            ->assertJsonPath('data.taxpayer_document', '00.000.000/0001-00')
            ->assertJsonPath('data.business_address', 'Rua dos Testes, 123 - Campo Grande/MS')
            ->assertJsonPath('data.conservation_instructions', 'Conservar em local seco e arejado.');

        // 10. Download real do PDF
        $pdfRes = $this->get("/rotulos/{$declaredId}/pdf")->assertOk();
        $pdfRes->assertHeader('Content-Type', 'application/pdf');
        $binary = $pdfRes->getContent();
        $this->assertStringStartsWith('%PDF-1.4', $binary);
        $this->assertStringContainsString('%%EOF', $binary);
        $this->assertStringContainsString('EMPRESA DE TESTE LTDA', $binary);
        $this->assertStringContainsString('00.000.000/0001-00', $binary);
        $this->assertStringContainsString('Rua dos Testes, 123 - Campo Grande/MS', $binary);
        $this->assertStringContainsString('Conservar em local seco e arejado.', $binary);
        $this->assertStringContainsString('1 1 1 rg', $binary);
        $this->assertStringContainsString('0.00 0.00 0.00 rg', $binary, 'A tabela vertical deve incluir a faixa preta da referência visual.');
        $this->assertStringContainsString('100 g', $binary);
        $this->assertStringContainsString('%VD*', $binary);
        $this->assertStringContainsString(' Tw ', $binary);
        $this->assertLessThan(strpos($binary, 'INGREDIENTES'), strpos($binary, 'INFORMA'));

        $transparentLabel = $this->putJson("/api/declared-nutrition-calculations/{$declaredId}/label-configuration", [
            ...$labelConfiguration,
            ...$labelFields,
            'transparent_nutrition_table' => true,
        ])->assertOk();
        $this->assertTrue($transparentLabel->json('data.transparent_nutrition_table'));

        $transparentPdf = $this->get("/rotulos/{$declaredId}/pdf")->assertOk()->getContent();
        $this->assertStringNotContainsString('1 1 1 rg', $transparentPdf);
        $this->assertSame(1, substr_count($transparentPdf, '%VD*'));

        // 11. O modelo horizontal divide os nutrientes em dois blocos lado a lado
        $this->putJson("/api/declared-nutrition-calculations/{$declaredId}/label-configuration", [
            ...$labelConfiguration,
            ...$labelFields,
            'layout_model' => 'HORIZONTAL',
        ])->assertOk()
            ->assertJsonPath('data.layout_model', 'HORIZONTAL');

        $horizontalPdf = $this->get("/rotulos/{$declaredId}/pdf")->assertOk()->getContent();
        $this->assertStringStartsWith('%PDF-1.4', $horizontalPdf);
        $this->assertSame(2, substr_count($horizontalPdf, '%VD*'), 'O modelo horizontal repete o cabeçalho das colunas em cada bloco.');
        $this->assertNotSame($transparentPdf, $horizontalPdf);
    }
}
