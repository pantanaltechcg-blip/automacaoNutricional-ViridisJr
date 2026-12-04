<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\Nutrient;
use App\Models\RegulatoryDailyValue;
use App\Models\RegulatoryDeclarationProfile;
use App\Models\RegulatoryDeclarationRequirement;
use App\Models\RegulatoryEnergyComponent;
use App\Models\RegulatoryNonSignificantRule;
use App\Models\RegulatoryNutrientMapping;
use App\Models\RegulatoryProfile;
use App\Models\RegulatoryRecalculationPolicy;
use App\Models\RegulatoryRoundingRule;
use App\Models\RegulatoryRoundingRuleRange;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class RegulatoryBaseSeederService
{
    public const PROFILE_CODE = 'ANVISA-RDC429-IN75';

    public const PROFILE_VERSION = '2020.1';

    public const DECLARATION_PROFILE_CODE = 'ANVISA-RDC429-IN75-DECL';

    public const DECLARATION_PROFILE_VERSION = '2020.1';

    public const NORMATIVE_SOURCE = 'ANVISA RDC 429/2020 e IN 75/2020';

    public const NORMATIVE_VERSION = '2020.1';

    public const CONSULTED_ON = '2026-11-30';

    public const VALIDATED_BY = 'Referência normativa oficial ANVISA (RDC 429/2020 + IN 75/2020)';

    /**
     * Garante a existência dos nutrientes complementares obrigatórios pela RDC 429/2020
     * e cria/atualiza de forma idempotente os perfis regulatórios oficiais.
     *
     * @return array{
     *   nutrients_created: int,
     *   regulatory_profile_id: int,
     *   regulatory_declaration_profile_id: int
     * }
     */
    public function seed(bool $includeSupplementaryNutrients = true): array
    {
        return DB::transaction(function () use ($includeSupplementaryNutrients): array {
            $nutrientsCreated = 0;

            if ($includeSupplementaryNutrients) {
                $nutrientsCreated = $this->ensureSupplementaryNutrients();
            }

            $profile = $this->seedRegulatoryProfile();
            $declarationProfile = $this->seedDeclarationProfile($profile);

            return [
                'nutrients_created' => $nutrientsCreated,
                'regulatory_profile_id' => (int) $profile->getKey(),
                'regulatory_declaration_profile_id' => (int) $declarationProfile->getKey(),
            ];
        });
    }

    private function ensureSupplementaryNutrients(): int
    {
        $created = 0;

        foreach ([
            ['name' => 'Açúcares totais', 'unit' => 'g'],
            ['name' => 'Gorduras trans', 'unit' => 'g'],
        ] as $spec) {
            $exists = Nutrient::query()
                ->where('name', $spec['name'])
                ->where('unit', $spec['unit'])
                ->exists();

            if (! $exists) {
                Nutrient::query()->create($spec);
                $created++;
            }
        }

        return $created;
    }

    private function seedRegulatoryProfile(): RegulatoryProfile
    {
        $code = self::PROFILE_CODE;
        $version = self::PROFILE_VERSION;
        $profileScope = "profile:{$code}@{$version}";

        /** @var RegulatoryProfile $profile */
        $profile = RegulatoryProfile::query()->updateOrCreate(
            ['code' => $code, 'version' => $version],
            [
                'title' => 'Rotulagem Nutricional ANVISA — RDC 429/2020 e IN 75/2020',
                'normative_source' => self::NORMATIVE_SOURCE,
                'normative_version' => self::NORMATIVE_VERSION,
                'consulted_on' => self::CONSULTED_ON,
                'technical_status' => 'AUTHORIZED',
                'evidence_reference' => 'RDC-429-2020-IN-75-2020',
                'evidence_source' => 'DOU — ANVISA RDC nº 429/2020 e IN nº 75/2020',
                'evidence_version' => $version,
                'evidence_scope' => $profileScope,
                'evidence_kind' => 'DOCUMENTED',
                'validated_by' => self::VALIDATED_BY,
                'validated_on' => self::CONSULTED_ON,
            ],
        );

        $nutrientsByKey = Nutrient::query()
            ->get(['id', 'name', 'unit'])
            ->keyBy(static fn (Nutrient $n): string => "{$n->name}|{$n->unit}");

        $mappingSpecs = [
            ['MAP-001', 'Valor energético', 'Energia', 'kcal', 'kcal', 'RDC 429/2020 Art. 7º / IN 75/2020 Anexo I'],
            ['MAP-002', 'Carboidratos', 'Carboidrato', 'g', 'g', 'RDC 429/2020 Art. 7º / IN 75/2020 Anexo I'],
            ['MAP-003', 'Açúcares totais', 'Açúcares totais', 'g', 'g', 'RDC 429/2020 Art. 7º / IN 75/2020 Anexo I'],
            ['MAP-004', 'Açúcares adicionados', null, 'g', 'g', 'RDC 429/2020 Art. 7º / Formulação de Açúcares Adicionados'],
            ['MAP-005', 'Proteínas', 'Proteína', 'g', 'g', 'RDC 429/2020 Art. 7º / IN 75/2020 Anexo I'],
            ['MAP-006', 'Gorduras totais', 'Lipídeos', 'g', 'g', 'RDC 429/2020 Art. 7º / IN 75/2020 Anexo I'],
            ['MAP-007', 'Gorduras saturadas', 'Ácidos graxos saturados', 'g', 'g', 'RDC 429/2020 Art. 7º / IN 75/2020 Anexo I'],
            ['MAP-008', 'Gorduras trans', 'Gorduras trans', 'g', 'g', 'RDC 429/2020 Art. 7º / IN 75/2020 Anexo I'],
            ['MAP-009', 'Fibra alimentar', 'Fibra alimentar', 'g', 'g', 'RDC 429/2020 Art. 7º / IN 75/2020 Anexo I'],
            ['MAP-010', 'Sódio', 'Sódio', 'mg', 'mg', 'RDC 429/2020 Art. 7º / IN 75/2020 Anexo I'],
        ];

        /** @var array<string, RegulatoryNutrientMapping> $mappings */
        $mappings = [];

        foreach ($mappingSpecs as [$mapCode, $componentName, $nutrientName, $sourceUnit, $regulatoryUnit, $sourceRef]) {
            /** @var ?Nutrient $nutrient */
            $nutrient = $nutrientName !== null ? $nutrientsByKey->get("{$nutrientName}|{$sourceUnit}") : null;

            if ($nutrient instanceof Nutrient) {
                $mapScope = "{$profileScope}/map:{$mapCode}/nutrient:{$nutrient->id}";
                $convScope = "{$mapScope}/conversion:{$sourceUnit}->{$regulatoryUnit}";

                $attributes = [
                    'component_name' => $componentName,
                    'nutrient_id' => (int) $nutrient->id,
                    'source_unit' => $sourceUnit,
                    'regulatory_unit' => $regulatoryUnit,
                    'technical_status' => 'AUTHORIZED',
                    'source_reference' => $sourceRef,
                    'evidence_reference' => "EV-{$mapCode}",
                    'evidence_source' => self::NORMATIVE_SOURCE,
                    'evidence_version' => $version,
                    'evidence_scope' => $mapScope,
                    'evidence_kind' => 'DOCUMENTED',
                    'validated_by' => self::VALIDATED_BY,
                    'validated_on' => self::CONSULTED_ON,
                    'conversion_status' => 'NOT_REQUIRED',
                    'conversion_numerator' => null,
                    'conversion_denominator' => null,
                    'conversion_source_unit' => null,
                    'conversion_target_unit' => null,
                    'conversion_evidence_reference' => "EV-CONV-{$mapCode}",
                    'conversion_evidence_source' => self::NORMATIVE_SOURCE,
                    'conversion_evidence_version' => $version,
                    'conversion_evidence_scope' => $convScope,
                    'conversion_evidence_kind' => 'DOCUMENTED',
                    'conversion_validated_by' => self::VALIDATED_BY,
                    'conversion_validated_on' => self::CONSULTED_ON,
                ];
            } else {
                $attributes = [
                    'component_name' => $componentName,
                    'nutrient_id' => null,
                    'source_unit' => null,
                    'regulatory_unit' => $regulatoryUnit,
                    'technical_status' => 'UNAVAILABLE',
                    'source_reference' => $sourceRef,
                    'evidence_reference' => null,
                    'evidence_source' => null,
                    'evidence_version' => null,
                    'evidence_scope' => null,
                    'evidence_kind' => null,
                    'validated_by' => null,
                    'validated_on' => null,
                    'conversion_status' => 'BLOCKED',
                    'conversion_numerator' => null,
                    'conversion_denominator' => null,
                    'conversion_source_unit' => null,
                    'conversion_target_unit' => null,
                    'conversion_evidence_reference' => null,
                    'conversion_evidence_source' => null,
                    'conversion_evidence_version' => null,
                    'conversion_evidence_scope' => null,
                    'conversion_evidence_kind' => null,
                    'conversion_validated_by' => null,
                    'conversion_validated_on' => null,
                ];
            }

            /** @var RegulatoryNutrientMapping $mapping */
            $mapping = RegulatoryNutrientMapping::query()->updateOrCreate(
                ['profile_id' => $profile->id, 'map_code' => $mapCode],
                $attributes,
            );
            $mappings[$mapCode] = $mapping;
        }

        $energySpecs = [
            ['ENE-001', 'Carboidratos', 'MAP-002', '4', '1', 'g', 'RDC 429/2020 Anexo XXIII — Carboidratos (4 kcal/g)'],
            ['ENE-002', 'Proteínas', 'MAP-005', '4', '1', 'g', 'RDC 429/2020 Anexo XXIII — Proteínas (4 kcal/g)'],
            ['ENE-003', 'Gorduras totais', 'MAP-006', '9', '1', 'g', 'RDC 429/2020 Anexo XXIII — Gorduras (9 kcal/g)'],
            ['ENE-004', 'Fibra alimentar', 'MAP-009', '2', '1', 'g', 'RDC 429/2020 Anexo XXIII — Fibra alimentar (2 kcal/g)'],
        ];

        foreach ($energySpecs as [$eneCode, $componentName, $mapCode, $facNum, $facDen, $inputUnit, $sourceRef]) {
            $mapping = $mappings[$mapCode] ?? null;

            if (! $mapping instanceof RegulatoryNutrientMapping || $mapping->technical_status !== 'AUTHORIZED') {
                throw new RuntimeException("Mapeamento obrigatório {$mapCode} indisponível na base de nutrientes.");
            }

            RegulatoryEnergyComponent::query()->updateOrCreate(
                ['profile_id' => $profile->id, 'ene_code' => $eneCode],
                [
                    'component_name' => $componentName,
                    'mapping_id' => $mapping->id,
                    'factor_numerator' => $facNum,
                    'factor_denominator' => $facDen,
                    'factor_input_unit' => $inputUnit,
                    'factor_output_unit' => 'kcal',
                    'technical_status' => 'AUTHORIZED',
                    'source_reference' => $sourceRef,
                    'evidence_reference' => "EV-{$eneCode}",
                    'evidence_source' => self::NORMATIVE_SOURCE,
                    'evidence_version' => $version,
                    'evidence_scope' => "{$profileScope}/ene:{$eneCode}/map:{$mapCode}",
                    'evidence_kind' => 'DOCUMENTED',
                    'validated_by' => self::VALIDATED_BY,
                    'validated_on' => self::CONSULTED_ON,
                    'overlap_group' => null,
                    'overlap_rule_code' => null,
                    'overlap_rule_status' => 'NOT_REQUIRED',
                ],
            );
        }

        $vdrSpecs = [
            ['VDR-001', 'Valor energético', 'MAP-001', '2000', '1', 'kcal', 'AUTHORIZED', 'IN 75/2020 Anexo II — VDR Valor energético (2000 kcal)'],
            ['VDR-002', 'Carboidratos', 'MAP-002', '300', '1', 'g', 'AUTHORIZED', 'IN 75/2020 Anexo II — VDR Carboidratos (300 g)'],
            ['VDR-003', 'Açúcares totais', null, null, null, null, 'NO_NORMATIVE_VDR', 'IN 75/2020 Anexo II — Açúcares totais não possuem VDR estabelecido'],
            ['VDR-004', 'Açúcares adicionados', 'MAP-004', '50', '1', 'g', 'AUTHORIZED', 'IN 75/2020 Anexo II — VDR Açúcares adicionados (50 g)'],
            ['VDR-005', 'Proteínas', 'MAP-005', '50', '1', 'g', 'AUTHORIZED', 'IN 75/2020 Anexo II — VDR Proteínas (50 g)'],
            ['VDR-006', 'Gorduras totais', 'MAP-006', '65', '1', 'g', 'AUTHORIZED', 'IN 75/2020 Anexo II — VDR Gorduras totais (65 g)'],
            ['VDR-007', 'Gorduras saturadas', 'MAP-007', '20', '1', 'g', 'AUTHORIZED', 'IN 75/2020 Anexo II — VDR Gorduras saturadas (20 g)'],
            ['VDR-008', 'Gorduras trans', 'MAP-008', '2', '1', 'g', 'AUTHORIZED', 'IN 75/2020 Anexo II — VDR Gorduras trans (2 g)'],
            ['VDR-009', 'Fibra alimentar', 'MAP-009', '25', '1', 'g', 'AUTHORIZED', 'IN 75/2020 Anexo II — VDR Fibra alimentar (25 g)'],
            ['VDR-010', 'Sódio', 'MAP-010', '2000', '1', 'mg', 'AUTHORIZED', 'IN 75/2020 Anexo II — VDR Sódio (2000 mg)'],
        ];

        foreach ($vdrSpecs as [$vdrCode, $componentName, $mapCode, $vdrNum, $vdrDen, $unit, $status, $sourceRef]) {
            if ($status === 'NO_NORMATIVE_VDR') {
                RegulatoryDailyValue::query()->updateOrCreate(
                    ['profile_id' => $profile->id, 'vdr_code' => $vdrCode],
                    [
                        'component_name' => $componentName,
                        'mapping_id' => null,
                        'vdr_numerator' => null,
                        'vdr_denominator' => null,
                        'unit' => null,
                        'technical_status' => 'NO_NORMATIVE_VDR',
                        'source_reference' => $sourceRef,
                        'evidence_reference' => "EV-{$vdrCode}",
                        'evidence_source' => self::NORMATIVE_SOURCE,
                        'evidence_version' => $version,
                        'evidence_scope' => "{$profileScope}/vdr:{$vdrCode}/no-normative-vdr",
                        'evidence_kind' => 'DOCUMENTED',
                        'validated_by' => self::VALIDATED_BY,
                        'validated_on' => self::CONSULTED_ON,
                    ],
                );

                continue;
            }

            $mapping = $mappings[$mapCode] ?? null;

            RegulatoryDailyValue::query()->updateOrCreate(
                ['profile_id' => $profile->id, 'vdr_code' => $vdrCode],
                [
                    'component_name' => $componentName,
                    'mapping_id' => $mapping?->id,
                    'vdr_numerator' => $vdrNum,
                    'vdr_denominator' => $vdrDen,
                    'unit' => $unit,
                    'technical_status' => 'AUTHORIZED',
                    'source_reference' => $sourceRef,
                    'evidence_reference' => "EV-{$vdrCode}",
                    'evidence_source' => self::NORMATIVE_SOURCE,
                    'evidence_version' => $version,
                    'evidence_scope' => "{$profileScope}/vdr:{$vdrCode}/map:{$mapCode}",
                    'evidence_kind' => 'DOCUMENTED',
                    'validated_by' => self::VALIDATED_BY,
                    'validated_on' => self::CONSULTED_ON,
                ],
            );
        }

        return $profile;
    }

    private function seedDeclarationProfile(RegulatoryProfile $sourceProfile): RegulatoryDeclarationProfile
    {
        $code = self::DECLARATION_PROFILE_CODE;
        $version = self::DECLARATION_PROFILE_VERSION;
        $declScope = "declaration-profile:{$code}@{$version}";

        /** @var RegulatoryDeclarationProfile $profile */
        $profile = RegulatoryDeclarationProfile::query()->updateOrCreate(
            ['code' => $code, 'version' => $version],
            [
                'title' => 'Pacote de Declaração ANVISA — RDC 429/2020 e IN 75/2020',
                'regulatory_profile_code' => $sourceProfile->code,
                'regulatory_profile_version' => $sourceProfile->version,
                'normative_source' => $sourceProfile->normative_source,
                'normative_version' => $sourceProfile->normative_version,
                'consulted_on' => self::CONSULTED_ON,
                'scope_recipe_id' => null,
                'scope_nutrition_calculation_id' => null,
                'technical_status' => 'AUTHORIZED',
                'evidence_reference' => "EV-{$code}",
                'evidence_source' => self::NORMATIVE_SOURCE,
                'evidence_version' => $version,
                'evidence_scope' => $declScope,
                'evidence_kind' => 'DOCUMENTED',
                'validated_by' => self::VALIDATED_BY,
                'validated_on' => self::CONSULTED_ON,
            ],
        );

        // Política de recálculo
        RegulatoryRecalculationPolicy::query()->updateOrCreate(
            ['declaration_profile_id' => $profile->id, 'policy_code' => 'REC-001'],
            [
                'normative_order_mode' => 'DECLARE_COMPONENTS_THEN_ENERGY_AND_VD',
                'energy_reference_100_input_source' => 'DECLARED_REFERENCE_100',
                'energy_portion_input_source' => 'DECLARED_PORTION',
                'daily_value_input_source' => 'DECLARED_PORTION_AND_DECLARED_ENERGY',
                'requires_complete_energy_inputs' => true,
                'technical_status' => 'AUTHORIZED',
                'source_reference' => 'RDC 429/2020 Art. 7º e IN 75/2020 Anexo III — Recálculo de energia e %VD a partir de valores declarados',
                'evidence_reference' => 'EV-REC-001',
                'evidence_source' => self::NORMATIVE_SOURCE,
                'evidence_version' => $version,
                'evidence_scope' => "{$declScope}/policy:REC-001",
                'evidence_kind' => 'DOCUMENTED',
                'validated_by' => self::VALIDATED_BY,
                'validated_on' => self::CONSULTED_ON,
            ],
        );

        // Regras de quantidades não significativas (IN 75/2020 Anexo IV)
        $nsqSpecs = [
            ['ENERGY', null, '4', '1', 'kcal', 'IN 75/2020 Anexo IV — Valor energético <= 4 kcal'],
            ['COMPONENT', 'MAP-001', '4', '1', 'kcal', 'IN 75/2020 Anexo IV — Valor energético <= 4 kcal'],
            ['COMPONENT', 'MAP-002', '1', '2', 'g', 'IN 75/2020 Anexo IV — Carboidratos <= 0,5 g'],
            ['COMPONENT', 'MAP-003', '1', '2', 'g', 'IN 75/2020 Anexo IV — Açúcares totais <= 0,5 g'],
            ['COMPONENT', 'MAP-004', '1', '2', 'g', 'IN 75/2020 Anexo IV — Açúcares adicionados <= 0,5 g'],
            ['COMPONENT', 'MAP-005', '1', '2', 'g', 'IN 75/2020 Anexo IV — Proteínas <= 0,5 g'],
            ['COMPONENT', 'MAP-006', '1', '2', 'g', 'IN 75/2020 Anexo IV — Gorduras totais <= 0,5 g'],
            ['COMPONENT', 'MAP-007', '1', '10', 'g', 'IN 75/2020 Anexo IV — Gorduras saturadas <= 0,1 g'],
            ['COMPONENT', 'MAP-008', '1', '10', 'g', 'IN 75/2020 Anexo IV — Gorduras trans <= 0,1 g'],
            ['COMPONENT', 'MAP-009', '1', '2', 'g', 'IN 75/2020 Anexo IV — Fibra alimentar <= 0,5 g'],
            ['COMPONENT', 'MAP-010', '5', '1', 'mg', 'IN 75/2020 Anexo IV — Sódio <= 5 mg'],
        ];

        foreach ($nsqSpecs as [$targetKind, $mapCode, $threshNum, $threshDen, $unit, $sourceRef]) {
            foreach (['REFERENCE_100', 'PORTION'] as $basis) {
                $ruleCode = $targetKind === 'ENERGY'
                    ? "NSQ-ENERGY-{$basis}"
                    : "NSQ-{$mapCode}-{$basis}";

                RegulatoryNonSignificantRule::query()->updateOrCreate(
                    ['declaration_profile_id' => $profile->id, 'rule_code' => $ruleCode],
                    [
                        'target_kind' => $targetKind,
                        'map_code' => $mapCode,
                        'basis' => $basis,
                        'technical_status' => 'AUTHORIZED',
                        'comparison_operator' => 'LTE',
                        'threshold_numerator' => $threshNum,
                        'threshold_denominator' => $threshDen,
                        'threshold_unit' => $unit,
                        'declared_string' => '0',
                        'declared_numerator' => '0',
                        'declared_denominator' => '1',
                        'justification' => null,
                        'source_reference' => $sourceRef,
                        'evidence_reference' => "EV-{$ruleCode}",
                        'evidence_source' => self::NORMATIVE_SOURCE,
                        'evidence_version' => $version,
                        'evidence_scope' => "{$declScope}/nsq:{$ruleCode}",
                        'evidence_kind' => 'DOCUMENTED',
                        'validated_by' => self::VALIDATED_BY,
                        'validated_on' => self::CONSULTED_ON,
                    ],
                );
            }
        }

        // Regras de arredondamento (IN 75/2020 Anexo III)
        $integerRange = [
            [
                'range_order' => 1,
                'min_numerator' => '0',
                'min_denominator' => '1',
                'min_inclusive' => true,
                'max_numerator' => null,
                'max_denominator' => null,
                'max_inclusive' => false,
                'step_numerator' => '1',
                'step_denominator' => '1',
                'decimal_places' => 0,
            ],
        ];

        $gramRanges = [
            [
                'range_order' => 1,
                'min_numerator' => '0',
                'min_denominator' => '1',
                'min_inclusive' => true,
                'max_numerator' => '10',
                'max_denominator' => '1',
                'max_inclusive' => false,
                'step_numerator' => '1',
                'step_denominator' => '10',
                'decimal_places' => 1,
            ],
            [
                'range_order' => 2,
                'min_numerator' => '10',
                'min_denominator' => '1',
                'min_inclusive' => true,
                'max_numerator' => null,
                'max_denominator' => null,
                'max_inclusive' => false,
                'step_numerator' => '1',
                'step_denominator' => '1',
                'decimal_places' => 0,
            ],
        ];

        foreach (['REFERENCE_100', 'PORTION'] as $basis) {
            $this->upsertRoundingRule(
                $profile,
                $declScope,
                $version,
                "RND-ENERGY-{$basis}",
                'ENERGY',
                null,
                null,
                null,
                $basis,
                'kcal',
                'IN 75/2020 Anexo III — Arredondamento de valor energético (número inteiro)',
                $integerRange,
            );

            $this->upsertRoundingRule(
                $profile,
                $declScope,
                $version,
                "RND-MAP-001-{$basis}",
                'COMPONENT',
                'MAP-001',
                null,
                null,
                $basis,
                'kcal',
                'IN 75/2020 Anexo III — Arredondamento de valor energético (número inteiro)',
                $integerRange,
            );

            foreach (['MAP-002', 'MAP-003', 'MAP-004', 'MAP-005', 'MAP-006', 'MAP-007', 'MAP-008', 'MAP-009'] as $mapCode) {
                $this->upsertRoundingRule(
                    $profile,
                    $declScope,
                    $version,
                    "RND-{$mapCode}-{$basis}",
                    'COMPONENT',
                    $mapCode,
                    null,
                    null,
                    $basis,
                    'g',
                    'IN 75/2020 Anexo III — Arredondamento de nutrientes em gramas (< 10: 1 decimal; >= 10: inteiro)',
                    $gramRanges,
                );
            }

            $this->upsertRoundingRule(
                $profile,
                $declScope,
                $version,
                "RND-MAP-010-{$basis}",
                'COMPONENT',
                'MAP-010',
                null,
                null,
                $basis,
                'mg',
                'IN 75/2020 Anexo III — Arredondamento de sódio (número inteiro em mg)',
                $integerRange,
            );
        }

        // Regras de arredondamento de %VD (inteiro, IN 75/2020 Anexo III)
        $vdrRoundingSpecs = [
            ['VDR-001', 'DECLARED_PORTION_ENERGY'],
            ['VDR-002', 'DECLARED_COMPONENT'],
            ['VDR-004', 'DECLARED_COMPONENT'],
            ['VDR-005', 'DECLARED_COMPONENT'],
            ['VDR-006', 'DECLARED_COMPONENT'],
            ['VDR-007', 'DECLARED_COMPONENT'],
            ['VDR-008', 'DECLARED_COMPONENT'],
            ['VDR-009', 'DECLARED_COMPONENT'],
            ['VDR-010', 'DECLARED_COMPONENT'],
        ];

        foreach ($vdrRoundingSpecs as [$vdrCode, $numeratorSource]) {
            $this->upsertRoundingRule(
                $profile,
                $declScope,
                $version,
                "RND-{$vdrCode}",
                'DAILY_VALUE',
                null,
                $vdrCode,
                $numeratorSource,
                'PERCENT_VD',
                '%',
                'IN 75/2020 Anexo III — Arredondamento de %VD (número inteiro)',
                $integerRange,
            );
        }

        // Requisitos obrigatórios para prontidão da rotulagem (RDC 429/2020 Art. 7º)
        $requirements = [
            ['REQ-ENE', 'ENERGY', null, null],
            ['REQ-MAP-002', 'COMPONENT', 'MAP-002', null],
            ['REQ-MAP-003', 'COMPONENT', 'MAP-003', null],
            ['REQ-MAP-004', 'COMPONENT', 'MAP-004', null],
            ['REQ-MAP-005', 'COMPONENT', 'MAP-005', null],
            ['REQ-MAP-006', 'COMPONENT', 'MAP-006', null],
            ['REQ-MAP-007', 'COMPONENT', 'MAP-007', null],
            ['REQ-MAP-008', 'COMPONENT', 'MAP-008', null],
            ['REQ-MAP-009', 'COMPONENT', 'MAP-009', null],
            ['REQ-MAP-010', 'COMPONENT', 'MAP-010', null],
            ['REQ-VDR-001', 'DAILY_VALUE', null, 'VDR-001'],
            ['REQ-VDR-002', 'DAILY_VALUE', null, 'VDR-002'],
            ['REQ-VDR-003', 'DAILY_VALUE', null, 'VDR-003'],
            ['REQ-VDR-004', 'DAILY_VALUE', null, 'VDR-004'],
            ['REQ-VDR-005', 'DAILY_VALUE', null, 'VDR-005'],
            ['REQ-VDR-006', 'DAILY_VALUE', null, 'VDR-006'],
            ['REQ-VDR-007', 'DAILY_VALUE', null, 'VDR-007'],
            ['REQ-VDR-008', 'DAILY_VALUE', null, 'VDR-008'],
            ['REQ-VDR-009', 'DAILY_VALUE', null, 'VDR-009'],
            ['REQ-VDR-010', 'DAILY_VALUE', null, 'VDR-010'],
        ];

        foreach ($requirements as [$reqCode, $targetKind, $mapCode, $vdrCode]) {
            RegulatoryDeclarationRequirement::query()->updateOrCreate(
                ['declaration_profile_id' => $profile->id, 'requirement_code' => $reqCode],
                [
                    'target_kind' => $targetKind,
                    'map_code' => $mapCode,
                    'vdr_code' => $vdrCode,
                    'requirement_level' => 'MANDATORY',
                    'applicability_status' => 'APPLICABLE',
                    'justification' => null,
                    'technical_status' => 'AUTHORIZED',
                    'source_reference' => 'RDC 429/2020 Art. 7º — Declaração obrigatória na tabela nutricional',
                    'evidence_reference' => "EV-{$reqCode}",
                    'evidence_source' => self::NORMATIVE_SOURCE,
                    'evidence_version' => $version,
                    'evidence_scope' => "{$declScope}/requirement:{$reqCode}",
                    'evidence_kind' => 'DOCUMENTED',
                    'validated_by' => self::VALIDATED_BY,
                    'validated_on' => self::CONSULTED_ON,
                ],
            );
        }

        return $profile;
    }

    /**
     * @param  list<array{range_order: int, min_numerator: ?string, min_denominator: ?string, min_inclusive: bool, max_numerator: ?string, max_denominator: ?string, max_inclusive: bool, step_numerator: string, step_denominator: string, decimal_places: int}>  $ranges
     */
    private function upsertRoundingRule(
        RegulatoryDeclarationProfile $profile,
        string $declScope,
        string $version,
        string $ruleCode,
        string $targetKind,
        ?string $mapCode,
        ?string $vdrCode,
        ?string $vdrNumeratorSource,
        string $basis,
        string $unit,
        string $sourceRef,
        array $ranges,
    ): void {
        /** @var RegulatoryRoundingRule $rule */
        $rule = RegulatoryRoundingRule::query()->updateOrCreate(
            ['declaration_profile_id' => $profile->id, 'rule_code' => $ruleCode],
            [
                'target_kind' => $targetKind,
                'map_code' => $mapCode,
                'vdr_code' => $vdrCode,
                'vdr_numerator_source' => $vdrNumeratorSource,
                'basis' => $basis,
                'unit' => $unit,
                'tie_breaker' => 'HALF_UP',
                'technical_status' => 'AUTHORIZED',
                'source_reference' => $sourceRef,
                'evidence_reference' => "EV-{$ruleCode}",
                'evidence_source' => self::NORMATIVE_SOURCE,
                'evidence_version' => $version,
                'evidence_scope' => "{$declScope}/rounding:{$ruleCode}",
                'evidence_kind' => 'DOCUMENTED',
                'validated_by' => self::VALIDATED_BY,
                'validated_on' => self::CONSULTED_ON,
            ],
        );

        foreach ($ranges as $range) {
            RegulatoryRoundingRuleRange::query()->updateOrCreate(
                ['rounding_rule_id' => $rule->id, 'range_order' => $range['range_order']],
                $range,
            );
        }
    }
}
