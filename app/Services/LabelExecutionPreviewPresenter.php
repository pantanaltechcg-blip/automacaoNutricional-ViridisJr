<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\DeclaredNutritionCalculation;
use App\Models\DeclaredNutritionCause;
use App\Models\DeclaredNutritionComponent;
use App\Models\DeclaredNutritionPercentage;
use App\Models\LabelConfiguration;

class LabelExecutionPreviewPresenter
{
    /** @var array<string, string> */
    private const NUTRIENT_LABELS_BY_MAP = [
        'MAP-002' => 'Carboidratos',
        'MAP-003' => 'Açúcares totais',
        'MAP-004' => 'Açúcares adicionados',
        'MAP-005' => 'Proteínas',
        'MAP-006' => 'Gorduras totais',
        'MAP-007' => 'Gorduras saturadas',
        'MAP-008' => 'Gorduras trans',
        'MAP-009' => 'Fibra alimentar',
        'MAP-010' => 'Sódio',
    ];

    /** @var array<string, string> */
    private const NUTRIENT_LABELS_BY_VDR = [
        'VDR-001' => 'Valor energético',
        'VDR-002' => 'Carboidratos',
        'VDR-003' => 'Açúcares totais',
        'VDR-004' => 'Açúcares adicionados',
        'VDR-005' => 'Proteínas',
        'VDR-006' => 'Gorduras totais',
        'VDR-007' => 'Gorduras saturadas',
        'VDR-008' => 'Gorduras trans',
        'VDR-009' => 'Fibra alimentar',
        'VDR-010' => 'Sódio',
    ];

    /** @var array<int, array{map: string, vdr: string, label: string}> */
    private const COMPONENT_ROWS = [
        ['map' => 'MAP-002', 'vdr' => 'VDR-002', 'label' => 'Carboidratos'],
        ['map' => 'MAP-003', 'vdr' => 'VDR-003', 'label' => 'Açúcares totais'],
        ['map' => 'MAP-004', 'vdr' => 'VDR-004', 'label' => 'Açúcares adicionados'],
        ['map' => 'MAP-005', 'vdr' => 'VDR-005', 'label' => 'Proteínas'],
        ['map' => 'MAP-006', 'vdr' => 'VDR-006', 'label' => 'Gorduras totais'],
        ['map' => 'MAP-007', 'vdr' => 'VDR-007', 'label' => 'Gorduras saturadas'],
        ['map' => 'MAP-008', 'vdr' => 'VDR-008', 'label' => 'Gorduras trans'],
        ['map' => 'MAP-009', 'vdr' => 'VDR-009', 'label' => 'Fibra alimentar'],
        ['map' => 'MAP-010', 'vdr' => 'VDR-010', 'label' => 'Sódio'],
    ];

    /** @var array<string, string> */
    private const READINESS_BLOCK_MESSAGES = [
        'PORTION_NOT_AUTHORIZED' => 'Porção de referência ainda não autorizada para rotulagem.',
        'DECLARATION_PROFILE_BLOCKED' => 'Perfil regulatório de declaração ainda não autorizado.',
        'RECALCULATION_POLICY_BLOCKED' => 'Política normativa de cálculo energético pendente de autorização.',
        'NO_DECLARATION_REQUIREMENTS' => 'Requisitos obrigatórios da tabela nutricional não configurados.',
        'REQUIREMENT_NOT_AUTHORIZED' => 'Há requisitos normativos pendentes de autorização.',
    ];

    /** @var array<string, string> */
    private const LAYOUT_LABELS = [
        LabelConfiguration::LAYOUT_VERTICAL => 'Vertical',
        LabelConfiguration::LAYOUT_HORIZONTAL => 'Horizontal',
        LabelConfiguration::LAYOUT_LINEAR => 'Linear',
    ];

    /**
     * @return array{
     *     id: int,
     *     recipe_id: int,
     *     recipe_name: string|null,
     *     title: string,
     *     product_name: string,
     *     sale_denomination: string|null,
     *     created_at_formatted: string,
     *     is_label_ready: bool,
     *     base_label: string,
     *     portion_display: string,
     *     servings_text: string|null,
     *     layout_label: string,
     *     dimensions_label: string,
     *     transparent_nutrition_table: bool,
     *     ingredients_list: string|null,
     *     allergens_notice: string|null,
     *     footer_meta: string|null,
     *     has_saved_config: bool,
     *     rows: array<int, array{label: string, base: string, portion: string, vd: string}>,
     *     pending_nutrients: array<int, string>,
     *     pending_vd_only: array<int, string>,
     *     other_pending_messages: array<int, string>,
     *     pending_count: int
     * }
     */
    public function present(DeclaredNutritionCalculation $calculation): array
    {
        $config = $calculation->labelConfiguration;
        $recipe = $calculation->recipe;

        $recipeName = $this->nullableTrim($recipe?->name);
        $configuredProductName = $this->nullableTrim($config?->product_name);
        $title = $configuredProductName ?? $recipeName ?? "Receita #{$calculation->source_recipe_id}";
        $productName = $configuredProductName ?? $recipeName ?? "Produto #{$calculation->source_recipe_id}";

        $layoutCode = $config?->layout_model ?? LabelConfiguration::LAYOUT_VERTICAL;
        $width = $this->formatDimension($config?->label_width_cm ?? '10');
        $height = $this->formatDimension($config?->label_height_cm ?? '15');

        $footerParts = array_values(array_filter([
            $this->nullableTrim($config?->net_weight_label),
            $this->prefixed('Lote: ', $config?->batch_code),
            $this->prefixed('Validade: ', $config?->expiry_date),
        ], static fn (?string $part): bool => $part !== null));

        $pending = $calculation->is_label_ready
            ? ['nutrients' => [], 'vd_only' => [], 'other' => []]
            : $this->summarizeReadinessCauses($calculation);

        return [
            'id' => (int) $calculation->id,
            'recipe_id' => (int) $calculation->source_recipe_id,
            'recipe_name' => $recipeName,
            'title' => $title,
            'product_name' => $productName,
            'sale_denomination' => $this->nullableTrim($config?->sale_denomination),
            'created_at_formatted' => $calculation->created_at?->format('d/m/Y H:i') ?? 'data indisponível',
            'is_label_ready' => (bool) $calculation->is_label_ready,
            'base_label' => $calculation->source_yield_unit === 'ml' ? '100 ml' : '100 g',
            'portion_display' => $this->formatPortionDisplay($calculation),
            'servings_text' => $this->nullableTrim($config?->servings_per_package_text),
            'layout_label' => self::LAYOUT_LABELS[$layoutCode] ?? 'Vertical',
            'dimensions_label' => "{$width} × {$height} cm",
            'transparent_nutrition_table' => (bool) ($config?->transparent_nutrition_table ?? false),
            'ingredients_list' => $this->nullableTrim($config?->ingredients_list),
            'allergens_notice' => $this->nullableTrim($config?->allergens_notice),
            'footer_meta' => $footerParts !== [] ? implode(' · ', $footerParts) : null,
            'has_saved_config' => $config !== null,
            'rows' => $this->buildTableRows($calculation),
            'pending_nutrients' => $pending['nutrients'],
            'pending_vd_only' => $pending['vd_only'],
            'other_pending_messages' => $pending['other'],
            'pending_count' => count($pending['nutrients']) + count($pending['vd_only']) + count($pending['other']),
        ];
    }

    /**
     * @return array<int, array{label: string, base: string, portion: string, vd: string}>
     */
    private function buildTableRows(DeclaredNutritionCalculation $calculation): array
    {
        $componentsByMap = $calculation->components->keyBy('map_code');
        $percentagesByVdr = $calculation->percentages->keyBy('vdr_code');
        $percentagesByMap = $calculation->percentages
            ->filter(static fn (DeclaredNutritionPercentage $pct): bool => $pct->map_code !== null)
            ->keyBy('map_code');

        $energyUnit = $this->nullableTrim($calculation->reference_100_energy_unit)
            ?? $this->nullableTrim($calculation->portion_energy_unit)
            ?? 'kcal';

        $rows = [
            [
                'label' => 'Valor energético',
                'base' => $this->formatDeclaredValue($calculation->reference_100_declared_energy_string, $energyUnit),
                'portion' => $this->formatDeclaredValue($calculation->portion_declared_energy_string, $energyUnit),
                'vd' => $this->formatVd($percentagesByVdr->get('VDR-001')),
            ],
        ];

        foreach (self::COMPONENT_ROWS as $definition) {
            /** @var DeclaredNutritionComponent|null $component */
            $component = $componentsByMap->get($definition['map']);
            $unit = $this->nullableTrim($component?->regulatory_unit) ?? '';

            /** @var DeclaredNutritionPercentage|null $percentage */
            $percentage = $percentagesByMap->get($definition['map']) ?? $percentagesByVdr->get($definition['vdr']);

            $rows[] = [
                'label' => $definition['label'],
                'base' => $this->formatDeclaredValue($component?->reference_100_declared_string, $unit),
                'portion' => $this->formatDeclaredValue($component?->portion_declared_string, $unit),
                'vd' => $this->formatVd($percentage),
            ];
        }

        return $rows;
    }

    /**
     * @return array{nutrients: array<int, string>, vd_only: array<int, string>, other: array<int, string>}
     */
    private function summarizeReadinessCauses(DeclaredNutritionCalculation $calculation): array
    {
        $nutrients = [];
        $vdCandidates = [];
        $other = [];

        $readinessCauses = $calculation->causes->where('scope', 'LABEL_READINESS');

        foreach ($readinessCauses as $cause) {
            if (! $cause instanceof DeclaredNutritionCause) {
                continue;
            }

            $code = (string) $cause->code;
            $detail = (string) ($cause->detail ?? '');

            if ($code === 'REQUIRED_ENERGY_UNAVAILABLE' || preg_match('/energia regulat[óo]ria/iu', $detail) === 1) {
                $this->addUnique($nutrients, 'Valor energético');

                continue;
            }

            if (preg_match('/\b(MAP-\d{3})\b/i', $detail, $mapMatch) === 1) {
                $mapCode = strtoupper($mapMatch[1]);
                $this->addUnique($nutrients, self::NUTRIENT_LABELS_BY_MAP[$mapCode] ?? $mapCode);

                continue;
            }

            if ($code === 'REQUIRED_COMPONENT_UNAVAILABLE') {
                $this->addUnique($nutrients, 'Nutriente obrigatório');

                continue;
            }

            if (preg_match('/\b(VDR-\d{3})\b/i', $detail, $vdrMatch) === 1) {
                $vdrCode = strtoupper($vdrMatch[1]);
                $this->addUnique($vdCandidates, self::NUTRIENT_LABELS_BY_VDR[$vdrCode] ?? $vdrCode);

                continue;
            }

            if ($code === 'REQUIRED_VD_UNAVAILABLE') {
                $this->addUnique($vdCandidates, '%VD obrigatório');

                continue;
            }

            if (isset(self::READINESS_BLOCK_MESSAGES[$code])) {
                $this->addUnique($other, self::READINESS_BLOCK_MESSAGES[$code]);

                continue;
            }

            $sanitized = $this->sanitizeUserText($detail !== '' ? $detail : $code);
            if ($sanitized !== '') {
                $this->addUnique($other, $sanitized);
            }
        }

        $vdOnly = array_values(array_filter(
            $vdCandidates,
            static fn (string $label): bool => ! in_array($label, $nutrients, true),
        ));

        return [
            'nutrients' => $nutrients,
            'vd_only' => $vdOnly,
            'other' => $other,
        ];
    }

    private function formatDeclaredValue(?string $raw, string $unit): string
    {
        if ($raw === null || trim($raw) === '') {
            return '—';
        }

        $formatted = str_replace('.', ',', trim($raw));

        return $unit !== '' ? "{$formatted} {$unit}" : $formatted;
    }

    private function formatVd(?DeclaredNutritionPercentage $percentage): string
    {
        if (! $percentage instanceof DeclaredNutritionPercentage) {
            return '—';
        }

        if ($percentage->availability === 'NO_NORMATIVE_VDR' || $percentage->vdr_technical_status === 'NO_NORMATIVE_VDR') {
            return '';
        }

        if ($percentage->declared_percentage_string === null || trim($percentage->declared_percentage_string) === '') {
            return '—';
        }

        return str_replace('.', ',', trim($percentage->declared_percentage_string)).'%';
    }

    private function formatPortionDisplay(DeclaredNutritionCalculation $calculation): string
    {
        $value = $this->formatDimension((string) $calculation->portion_value);
        $unit = trim((string) $calculation->portion_unit);
        $base = trim("{$value} {$unit}");
        $household = $this->nullableTrim($calculation->household_measure);

        if ($household !== null) {
            return "{$base} ({$household})";
        }

        return $base !== '' ? $base : '—';
    }

    private function formatDimension(mixed $raw): string
    {
        $value = trim((string) $raw);
        if ($value === '') {
            return '—';
        }

        if (str_contains($value, '.')) {
            $value = rtrim(rtrim($value, '0'), '.');
        }

        return str_replace('.', ',', $value);
    }

    private function sanitizeUserText(string $value): string
    {
        $cleaned = preg_replace('/\bfeatures?(?:\s*#?\s*\d+(?:\s*[–-]\s*\d+)?)?\b/iu', 'etapa', $value) ?? $value;

        return trim($cleaned);
    }

    private function prefixed(string $prefix, mixed $value): ?string
    {
        $clean = $this->nullableTrim($value);

        return $clean !== null ? $prefix.$clean : null;
    }

    private function nullableTrim(mixed $value): ?string
    {
        if ($value === null) {
            return null;
        }

        $trimmed = trim((string) $value);

        return $trimmed === '' ? null : $trimmed;
    }

    /**
     * @param  array<int, string>  $list
     */
    private function addUnique(array &$list, string $value): void
    {
        if (! in_array($value, $list, true)) {
            $list[] = $value;
        }
    }
}
