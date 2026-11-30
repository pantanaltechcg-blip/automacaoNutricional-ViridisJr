<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\AddedSugarsFormulation;
use App\Models\AddedSugarsFormulationVersion;
use App\Models\DeclaredNutritionCalculation;
use App\Models\Recipe;
use App\Models\RecipeNutrientResolution;
use App\Models\RecipeNutrientResolutionVersion;
use App\Models\RegulatoryDeclarationProfile;
use App\Models\RegulatoryProfile;
use App\Models\ServingDailyValueCalculation;
use Illuminate\Validation\ValidationException;

class RecipeRegulatoryRecalculationService
{
    public function __construct(
        private NutritionCalculationService $nutritionCalculationService,
        private AddedSugarsEvaluationService $addedSugarsEvaluationService,
        private NutrientResolutionEvaluationService $nutrientResolutionEvaluationService,
        private RegulatoryReferenceService $regulatoryReferenceService,
        private ServingDailyValueCalculationService $servingDailyValueCalculationService,
        private DeclaredNutritionCalculationService $declaredNutritionCalculationService,
    ) {}

    /**
     * Re-executa toda a esteira 003 -> 007 -> Resolução de Nutrientes -> Porção -> 004 -> 005
     * reaproveitando o último contexto regulatório/porção autorizado da receita.
     */
    public function recalculate(Recipe $recipe): DeclaredNutritionCalculation
    {
        $lastServing = ServingDailyValueCalculation::query()
            ->where('source_recipe_id', $recipe->id)
            ->with(['energyComponents'])
            ->orderByDesc('id')
            ->first();

        if (! $lastServing instanceof ServingDailyValueCalculation) {
            throw ValidationException::withMessages([
                'recipe' => 'Ainda não existe um cálculo por porção anterior para esta receita. Volte ao cadastro da receita e clique em "Gerar tabela nutricional".',
            ]);
        }

        $profile = RegulatoryProfile::query()
            ->where('code', $lastServing->regulatory_profile_code)
            ->where('version', $lastServing->regulatory_profile_version)
            ->first();

        $declarationProfile = RegulatoryDeclarationProfile::query()
            ->where('regulatory_profile_code', $lastServing->regulatory_profile_code)
            ->where('regulatory_profile_version', $lastServing->regulatory_profile_version)
            ->where('technical_status', 'AUTHORIZED')
            ->orderByDesc('id')
            ->first();

        if (! $profile instanceof RegulatoryProfile || ! $declarationProfile instanceof RegulatoryDeclarationProfile) {
            throw ValidationException::withMessages([
                'regulatory_profile' => 'O perfil regulatório utilizado anteriormente não está mais disponível ou autorizado.',
            ]);
        }

        // 1. Nova execução 003 (preserva TACO pura e imutável)
        $calc003 = $this->nutritionCalculationService->create($recipe);

        // 2. Avalia última versão de Açúcares Adicionados (007), se existir
        $addedSugarsEvaluationId = null;
        $addedFormulation = AddedSugarsFormulation::query()
            ->where('recipe_id', $recipe->id)
            ->with(['versions' => fn ($q) => $q->orderByDesc('version_number')])
            ->first();
        $latestAddedVersion = $addedFormulation?->versions->first();
        if ($latestAddedVersion instanceof AddedSugarsFormulationVersion) {
            $addedEval = $this->addedSugarsEvaluationService->create($calc003, (int) $latestAddedVersion->id);
            $addedSugarsEvaluationId = (int) $addedEval->id;
        }

        // 3. Avalia última versão de Resoluções Técnicas de Nutrientes, se existir
        $nutrientResolutionEvaluationId = null;
        $resolution = RecipeNutrientResolution::query()
            ->where('recipe_id', $recipe->id)
            ->with(['versions' => fn ($q) => $q->orderByDesc('version_number')])
            ->first();
        $latestResolutionVersion = $resolution?->versions->first();
        if ($latestResolutionVersion instanceof RecipeNutrientResolutionVersion) {
            $resEval = $this->nutrientResolutionEvaluationService->create($calc003, (int) $latestResolutionVersion->id);
            $nutrientResolutionEvaluationId = (int) $resEval->id;
        }

        // 4. Reaplica autorização técnica de porção e aplicabilidades energéticas
        $energyApplicabilities = [];
        foreach ($lastServing->energyComponents as $ene) {
            $energyApplicabilities[$ene->ene_code] = [
                'status' => $ene->applicability_status,
                'justification' => $ene->non_applicability_justification,
            ];
        }

        $authResult = $this->regulatoryReferenceService->authorizePortionAndEnergy($calc003, [
            'regulatory_profile_id' => (int) $profile->id,
            'portion_value' => (string) $lastServing->getRawOriginal('portion_value'),
            'portion_unit' => $lastServing->portion_unit,
            'household_measure_mode' => $lastServing->household_measure_mode,
            'household_measure' => $lastServing->household_measure,
            'justification' => $lastServing->portion_justification,
            'reference_code' => $lastServing->portion_reference_code,
            'reference_version' => $lastServing->portion_reference_version,
            'reference_source' => $lastServing->portion_reference_source,
            'validated_by' => $lastServing->portion_validated_by ?? 'Responsável Técnico',
            'validated_on' => now()->toDateString(),
            'energy_applicabilities' => $energyApplicabilities,
        ]);

        // 5. Executa 004 (porção, resultados regulatórios, energia e %VD)
        $servingInput = [
            'portion' => [
                'value' => (string) $lastServing->getRawOriginal('portion_value'),
                'unit' => $lastServing->portion_unit,
                'household_measure' => $lastServing->household_measure,
            ],
            'portion_authorization_id' => (int) $authResult['portion_authorization']->id,
            'regulatory_profile_id' => (int) $profile->id,
        ];

        if ($addedSugarsEvaluationId !== null) {
            $servingInput['added_sugars_evaluation_id'] = $addedSugarsEvaluationId;
        }

        if ($nutrientResolutionEvaluationId !== null) {
            $servingInput['nutrient_resolution_evaluation_id'] = $nutrientResolutionEvaluationId;
        }

        $calc004 = $this->servingDailyValueCalculationService->create($calc003, $servingInput);

        // 6. Executa 005 (declaração nutricional final, arredondamento, NSQ e prontidão)
        return $this->declaredNutritionCalculationService->create($calc004, [
            'regulatory_declaration_profile_id' => (int) $declarationProfile->id,
        ]);
    }
}
