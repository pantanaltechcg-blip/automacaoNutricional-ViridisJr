<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Models\DeclaredNutritionCalculation;
use App\Models\DeclaredNutritionCause;
use App\Models\DeclaredNutritionComponent;
use App\Models\DeclaredNutritionPercentage;
use App\Models\LabelConfiguration;
use App\Models\Recipe;
use App\Services\LabelExecutionPreviewPresenter;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use PHPUnit\Framework\TestCase;

class LabelExecutionPreviewPresenterTest extends TestCase
{
    public function test_presents_recipe_name_saved_configuration_and_preserved_nutrition_values(): void
    {
        $calculation = new DeclaredNutritionCalculation;
        $calculation->setDateFormat('Y-m-d H:i:s');
        $calculation->forceFill([
            'id' => 13,
            'source_recipe_id' => 4,
            'source_yield_unit' => 'g',
            'portion_value' => '50.00',
            'portion_unit' => 'g',
            'household_measure' => '1 fatia',
            'reference_100_declared_energy_string' => '320',
            'reference_100_energy_unit' => 'kcal',
            'portion_declared_energy_string' => '160',
            'portion_energy_unit' => 'kcal',
            'is_label_ready' => true,
            'created_at' => Carbon::parse('2026-12-16 22:10:00'),
        ]);

        $recipe = new Recipe;
        $recipe->forceFill(['id' => 4, 'name' => 'Bolo de Cenoura']);

        $config = new LabelConfiguration;
        $config->forceFill([
            'product_name' => 'Bolo de Cenoura Viridis',
            'sale_denomination' => 'Bolo sabor cenoura',
            'ingredients_list' => 'Cenoura, farinha de trigo, ovos.',
            'allergens_notice' => 'ALÉRGICOS: CONTÉM TRIGO E OVOS.',
            'net_weight_label' => 'Peso líquido: 400 g',
            'batch_code' => 'L2026-01',
            'expiry_date' => '12/2027',
            'servings_per_package_text' => '8',
            'layout_model' => LabelConfiguration::LAYOUT_HORIZONTAL,
            'label_width_cm' => '12.50',
            'label_height_cm' => '15.00',
            'transparent_nutrition_table' => true,
        ]);

        $carb = new DeclaredNutritionComponent;
        $carb->forceFill([
            'map_code' => 'MAP-002',
            'regulatory_unit' => 'g',
            'reference_100_declared_string' => '45.5',
            'portion_declared_string' => '23',
        ]);

        $carbPct = new DeclaredNutritionPercentage;
        $carbPct->forceFill([
            'vdr_code' => 'VDR-002',
            'map_code' => 'MAP-002',
            'availability' => 'AVAILABLE',
            'declared_percentage_string' => '8',
        ]);

        $sugarsPct = new DeclaredNutritionPercentage;
        $sugarsPct->forceFill([
            'vdr_code' => 'VDR-003',
            'map_code' => 'MAP-003',
            'availability' => 'NO_NORMATIVE_VDR',
            'vdr_technical_status' => 'NO_NORMATIVE_VDR',
        ]);

        $internalCause = new DeclaredNutritionCause;
        $internalCause->forceFill([
            'scope' => 'COMPONENT_REFERENCE_100',
            'code' => 'QUALITATIVE_STATE_PRESENT',
            'detail' => null,
        ]);

        $calculation->setRelation('recipe', $recipe);
        $calculation->setRelation('labelConfiguration', $config);
        $calculation->setRelation('components', new Collection([$carb]));
        $calculation->setRelation('percentages', new Collection([$carbPct, $sugarsPct]));
        $calculation->setRelation('causes', new Collection([$internalCause]));

        $presenter = new LabelExecutionPreviewPresenter;
        $preview = $presenter->present($calculation);

        $this->assertSame('Bolo de Cenoura Viridis', $preview['title']);
        $this->assertSame('Bolo de Cenoura', $preview['recipe_name']);
        $this->assertSame('Bolo sabor cenoura', $preview['sale_denomination']);
        $this->assertSame('16/12/2026 22:10', $preview['created_at_formatted']);
        $this->assertTrue($preview['is_label_ready']);
        $this->assertSame('Horizontal', $preview['layout_label']);
        $this->assertSame('12,5 × 15 cm', $preview['dimensions_label']);
        $this->assertSame('50 g (1 fatia)', $preview['portion_display']);
        $this->assertSame('Peso líquido: 400 g · Lote: L2026-01 · Validade: 12/2027', $preview['footer_meta']);
        $this->assertTrue($preview['transparent_nutrition_table']);
        $this->assertSame([], $preview['pending_nutrients']);
        $this->assertSame(0, $preview['pending_count']);

        $this->assertSame('Valor energético', $preview['rows'][0]['label']);
        $this->assertSame('320 kcal', $preview['rows'][0]['base']);
        $this->assertSame('160 kcal', $preview['rows'][0]['portion']);

        $this->assertSame('Carboidratos', $preview['rows'][1]['label']);
        $this->assertSame('45,5 g', $preview['rows'][1]['base']);
        $this->assertSame('23 g', $preview['rows'][1]['portion']);
        $this->assertSame('8%', $preview['rows'][1]['vd']);

        $this->assertSame('Açúcares totais', $preview['rows'][2]['label']);
        $this->assertSame('', $preview['rows'][2]['vd']);
    }

    public function test_summarizes_readiness_causes_without_exposing_raw_component_codes(): void
    {
        $calculation = new DeclaredNutritionCalculation;
        $calculation->setDateFormat('Y-m-d H:i:s');
        $calculation->forceFill([
            'id' => 20,
            'source_recipe_id' => 7,
            'source_yield_unit' => 'ml',
            'portion_value' => '200',
            'portion_unit' => 'ml',
            'is_label_ready' => false,
            'created_at' => Carbon::parse('2026-12-20 14:30:00'),
        ]);

        $recipe = new Recipe;
        $recipe->forceFill(['id' => 7, 'name' => 'Suco Verde']);

        $causes = new Collection([
            (new DeclaredNutritionCause)->forceFill([
                'scope' => 'LABEL_READINESS',
                'code' => 'REQUIRED_ENERGY_UNAVAILABLE',
                'detail' => 'Energia regulatória final indisponível em 100 g/100 ml ou porção.',
            ]),
            (new DeclaredNutritionCause)->forceFill([
                'scope' => 'LABEL_READINESS',
                'code' => 'REQUIRED_COMPONENT_UNAVAILABLE',
                'detail' => 'MAP-002 indisponível ou incompleto em 100 g/100 ml ou porção.',
            ]),
            (new DeclaredNutritionCause)->forceFill([
                'scope' => 'LABEL_READINESS',
                'code' => 'REQUIRED_VD_UNAVAILABLE',
                'detail' => 'VDR-002 indisponível para declaração.',
            ]),
            (new DeclaredNutritionCause)->forceFill([
                'scope' => 'LABEL_READINESS',
                'code' => 'REQUIRED_VD_UNAVAILABLE',
                'detail' => 'VDR-010 indisponível para declaração.',
            ]),
            (new DeclaredNutritionCause)->forceFill([
                'scope' => 'LABEL_READINESS',
                'code' => 'PORTION_NOT_AUTHORIZED',
                'detail' => null,
            ]),
            (new DeclaredNutritionCause)->forceFill([
                'scope' => 'COMPONENT_PORTION',
                'code' => 'INCOMPLETE_SOURCE_VALUE',
                'detail' => null,
            ]),
        ]);

        $calculation->setRelation('recipe', $recipe);
        $calculation->setRelation('labelConfiguration', null);
        $calculation->setRelation('components', new Collection);
        $calculation->setRelation('percentages', new Collection);
        $calculation->setRelation('causes', $causes);

        $preview = (new LabelExecutionPreviewPresenter)->present($calculation);

        $this->assertSame('Suco Verde', $preview['title']);
        $this->assertSame('100 ml', $preview['base_label']);
        $this->assertSame('Vertical', $preview['layout_label']);
        $this->assertSame('10 × 15 cm', $preview['dimensions_label']);
        $this->assertFalse($preview['has_saved_config']);
        $this->assertSame(['Valor energético', 'Carboidratos'], $preview['pending_nutrients']);
        $this->assertSame(['Sódio'], $preview['pending_vd_only']);
        $this->assertSame(['Porção de referência ainda não autorizada para rotulagem.'], $preview['other_pending_messages']);
        $this->assertSame(4, $preview['pending_count']);
    }
}
