<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\DeclaredNutritionCalculation;
use App\Models\LabelConfiguration;
use App\Models\Recipe;
use App\Models\RecipeIngredient;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Support\Str;

class LabelConfigurationService
{
    /**
     * Retorna a configuração persistida do rótulo ou monta os valores padrão a partir da receita e declaração.
     *
     * @return array<string, mixed>
     */
    public function retrieveOrBuildDefault(DeclaredNutritionCalculation $declared): array
    {
        $existing = LabelConfiguration::query()
            ->where('declared_nutrition_calculation_id', $declared->id)
            ->first();

        $recipe = Recipe::query()
            ->with(['ingredients.food'])
            ->find($declared->source_recipe_id);

        $defaultProductName = $recipe?->name ?? "Produto #{$declared->source_recipe_id}";
        $defaultIngredientsList = $this->buildDefaultIngredientsList($recipe);
        $defaultServingsText = $this->calculateServingsPerPackage($recipe, $declared) ?? '';
        $defaultNetWeight = $this->buildDefaultNetWeightLabel($recipe);
        $defaultFileName = Str::slug($defaultProductName).'-rotulo.pdf';

        if ($existing instanceof LabelConfiguration) {
            $persistedServings = $this->cleanServingsText($existing->servings_per_package_text);

            return [
                'id' => (int) $existing->id,
                'declared_nutrition_calculation_id' => (int) $existing->declared_nutrition_calculation_id,
                'product_name' => $existing->product_name,
                'sale_denomination' => $existing->sale_denomination ?? '',
                'ingredients_list' => $existing->ingredients_list ?? $defaultIngredientsList,
                'allergens_notice' => $existing->allergens_notice ?? '',
                'legal_name' => $existing->legal_name ?? '',
                'taxpayer_document' => $existing->taxpayer_document ?? '',
                'business_address' => $existing->business_address ?? '',
                'conservation_instructions' => $existing->conservation_instructions ?? '',
                'transparent_nutrition_table' => (bool) $existing->transparent_nutrition_table,
                'batch_code' => $existing->batch_code ?? '',
                'expiry_date' => $existing->expiry_date ?? '',
                'net_weight_label' => $existing->net_weight_label ?? $defaultNetWeight,
                'manufacturer_contact' => $existing->manufacturer_contact ?? '',
                'servings_per_package_text' => $persistedServings ?? $defaultServingsText,
                'layout_model' => $existing->layout_model,
                'font_size_pt' => (int) $existing->font_size_pt,
                'label_width_cm' => (string) $existing->label_width_cm,
                'label_height_cm' => (string) $existing->label_height_cm,
                'file_name' => $existing->file_name ?: $defaultFileName,
                'persisted' => true,
            ];
        }

        return [
            'id' => null,
            'declared_nutrition_calculation_id' => (int) $declared->id,
            'product_name' => $defaultProductName,
            'sale_denomination' => '',
            'ingredients_list' => $defaultIngredientsList,
            'allergens_notice' => '',
            'legal_name' => '',
            'taxpayer_document' => '',
            'business_address' => '',
            'conservation_instructions' => '',
            'transparent_nutrition_table' => false,
            'batch_code' => '',
            'expiry_date' => '',
            'net_weight_label' => $defaultNetWeight,
            'manufacturer_contact' => '',
            'servings_per_package_text' => $defaultServingsText,
            'layout_model' => LabelConfiguration::LAYOUT_VERTICAL,
            'font_size_pt' => 10,
            'label_width_cm' => '10.00',
            'label_height_cm' => '15.00',
            'file_name' => $defaultFileName,
            'persisted' => false,
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public function upsert(DeclaredNutritionCalculation $declared, array $data): array
    {
        $fileName = isset($data['file_name']) && trim((string) $data['file_name']) !== ''
            ? trim((string) $data['file_name'])
            : Str::slug((string) $data['product_name']).'-rotulo.pdf';

        if (! str_ends_with(strtolower($fileName), '.pdf')) {
            $fileName .= '.pdf';
        }

        LabelConfiguration::query()->updateOrCreate(
            ['declared_nutrition_calculation_id' => $declared->id],
            [
                'product_name' => trim((string) $data['product_name']),
                'sale_denomination' => $this->nullableTrim($data['sale_denomination'] ?? null),
                'ingredients_list' => $this->nullableTrim($data['ingredients_list'] ?? null),
                'allergens_notice' => $this->nullableTrim($data['allergens_notice'] ?? null),
                'legal_name' => $this->nullableTrim($data['legal_name'] ?? null),
                'taxpayer_document' => $this->nullableTrim($data['taxpayer_document'] ?? null),
                'business_address' => $this->nullableTrim($data['business_address'] ?? null),
                'conservation_instructions' => $this->nullableTrim($data['conservation_instructions'] ?? null),
                'transparent_nutrition_table' => (bool) ($data['transparent_nutrition_table'] ?? false),
                'batch_code' => $this->nullableTrim($data['batch_code'] ?? null),
                'expiry_date' => $this->nullableTrim($data['expiry_date'] ?? null),
                'net_weight_label' => $this->nullableTrim($data['net_weight_label'] ?? null),
                'manufacturer_contact' => $this->nullableTrim($data['manufacturer_contact'] ?? null),
                'servings_per_package_text' => $this->cleanServingsText($data['servings_per_package_text'] ?? null),
                'layout_model' => (string) ($data['layout_model'] ?? LabelConfiguration::LAYOUT_VERTICAL),
                'font_size_pt' => (int) ($data['font_size_pt'] ?? 10),
                'label_width_cm' => (string) ($data['label_width_cm'] ?? '10.00'),
                'label_height_cm' => (string) ($data['label_height_cm'] ?? '15.00'),
                'file_name' => $fileName,
            ],
        );

        return $this->retrieveOrBuildDefault($declared);
    }

    public function calculateServingsPerPackage(?Recipe $recipe, DeclaredNutritionCalculation $declared): ?string
    {
        if (! $recipe instanceof Recipe || $recipe->package_net_value === null || $recipe->package_net_unit === null) {
            return null;
        }

        if ($recipe->package_net_unit !== $declared->portion_unit) {
            return null;
        }

        $packageVal = BigDecimal::of((string) $recipe->package_net_value);
        $portionVal = BigDecimal::of((string) $declared->portion_value);

        if ($portionVal->isZero() || $portionVal->isNegative()) {
            return null;
        }

        $exact = $packageVal->dividedBy($portionVal, 4, RoundingMode::HalfUp);
        $roundedInt = $exact->toScale(0, RoundingMode::HalfUp);
        $isExactInteger = $exact->compareTo($roundedInt) === 0;

        if ($isExactInteger) {
            return (string) $roundedInt;
        }

        return 'Cerca de '.(string) $roundedInt;
    }

    private function cleanServingsText(mixed $value): ?string
    {
        $trimmed = $this->nullableTrim($value);
        if ($trimmed === null || in_array($trimmed, ['—', '-', '–'], true)) {
            return null;
        }

        return $trimmed;
    }

    private function buildDefaultIngredientsList(?Recipe $recipe): string
    {
        if (! $recipe instanceof Recipe || $recipe->ingredients->isEmpty()) {
            return '';
        }

        // RDC 727/2022: ingredientes em ordem decrescente de proporção
        $sorted = $recipe->ingredients
            ->sortByDesc(static fn (RecipeIngredient $ing): float => (float) $ing->quantity)
            ->values();

        $names = $sorted
            ->map(static function (RecipeIngredient $ing): string {
                $rawName = $ing->food?->name ?? "Ingrediente #{$ing->food_id}";
                if (strtoupper((string) ($ing->food?->source ?? '')) === 'TACO') {
                    return trim((string) preg_replace('/\s+/', ' ', str_replace(',', ' ', $rawName)));
                }

                return trim($rawName);
            })
            ->all();

        return implode(', ', $names).'.';
    }

    private function buildDefaultNetWeightLabel(?Recipe $recipe): string
    {
        if (! $recipe instanceof Recipe || $recipe->package_net_value === null || $recipe->package_net_unit === null) {
            return '';
        }

        $raw = trim((string) $recipe->package_net_value);
        $value = str_contains($raw, '.') ? rtrim(rtrim($raw, '0'), '.') : $raw;
        $value = str_replace('.', ',', $value);

        return "Peso líquido: {$value} {$recipe->package_net_unit}";
    }

    private function nullableTrim(mixed $value): ?string
    {
        if ($value === null) {
            return null;
        }

        $trimmed = trim((string) $value);

        return $trimmed === '' ? null : $trimmed;
    }
}
