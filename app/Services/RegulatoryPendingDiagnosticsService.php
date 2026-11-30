<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\AddedSugarsFormulation;
use App\Models\AddedSugarsFormulationIngredient;
use App\Models\AddedSugarsFormulationValidation;
use App\Models\AddedSugarsFormulationVersion;
use App\Models\DeclaredNutritionCalculation;
use App\Models\FoodNutrient;
use App\Models\Recipe;
use App\Models\RecipeNutrientResolution;
use App\Models\RecipeNutrientResolutionItem;
use App\Models\RecipeNutrientResolutionValidation;
use App\Models\RecipeNutrientResolutionVersion;
use App\Models\RegulatoryProfile;
use App\Models\ServingDailyValueCalculation;

class RegulatoryPendingDiagnosticsService
{
    public function __construct(
        private RegulatoryReferenceService $regulatoryReferences,
        private RecipeNutrientResolutionService $resolutionService,
    ) {}

    /**
     * Monta diagnóstico completo e acionável de todas as pendências regulatórias
     * que impedem `is_label_ready = true` para a tabela nutricional da receita.
     *
     * @return array<string, mixed>
     */
    public function diagnose(Recipe $recipe): array
    {
        $recipe->load([
            'ingredients' => fn ($q) => $q->orderBy('position')->with('food'),
        ]);

        $latestDeclared = DeclaredNutritionCalculation::query()
            ->where('source_recipe_id', $recipe->id)
            ->with(['causes' => fn ($q) => $q->where('scope', 'LABEL_READINESS')->orderBy('scope_key')])
            ->orderByDesc('id')
            ->first();

        $latestServing = ServingDailyValueCalculation::query()
            ->where('source_recipe_id', $recipe->id)
            ->orderByDesc('id')
            ->first();

        $profile = $this->resolveRegulatoryProfile($latestServing);

        $latestResolution = $this->resolutionService->retrieveForRecipe($recipe);
        /** @var ?RecipeNutrientResolutionVersion $latestResolutionVersion */
        $latestResolutionVersion = $latestResolution instanceof RecipeNutrientResolution
            ? $latestResolution->versions->sortByDesc('version_number')->first()
            : null;
        /** @var ?RecipeNutrientResolutionValidation $latestResolutionValidation */
        $latestResolutionValidation = $latestResolutionVersion instanceof RecipeNutrientResolutionVersion
            ? $latestResolutionVersion->validations->sortByDesc('id')->first()
            : null;

        $savedItemsByKey = [];
        if ($latestResolutionVersion instanceof RecipeNutrientResolutionVersion) {
            foreach ($latestResolutionVersion->items as $savedItem) {
                $savedItemsByKey["{$savedItem->position}:{$savedItem->food_id}:{$savedItem->nutrient_id}"] = $savedItem;
            }
        }

        // Nutrientes obrigatórios mapeados (MAP-002 a MAP-010, exceto MAP-001 energia e MAP-004 açúcares adicionados)
        $targetMappings = $profile instanceof RegulatoryProfile
            ? $profile->mappings
                ->filter(static fn ($m): bool => $m->nutrient_id !== null
                    && $m->technical_status === 'AUTHORIZED'
                    && ! in_array($m->map_code, ['MAP-001', 'MAP-004'], true))
                ->sortBy('map_code')
                ->values()
            : collect();

        $foodIds = $recipe->ingredients->pluck('food_id')->map(static fn ($id): int => (int) $id)->unique()->values()->all();
        $nutrientIds = $targetMappings->pluck('nutrient_id')->map(static fn ($id): int => (int) $id)->unique()->values()->all();

        $foodNutrientsByKey = FoodNutrient::query()
            ->whereIn('food_id', $foodIds)
            ->whereIn('nutrient_id', $nutrientIds)
            ->get()
            ->keyBy(static fn (FoodNutrient $fn): string => "{$fn->food_id}:{$fn->nutrient_id}");

        $suggestionsByKey = $this->resolutionService->findLatestAuthorizedSuggestions(
            $foodIds,
            $nutrientIds,
            (int) $recipe->id,
        );

        $pendingNutrients = [];
        $totalPendingItems = 0;
        $unresolvedItems = 0;

        foreach ($targetMappings as $mapping) {
            $nutrientId = (int) $mapping->nutrient_id;
            $items = [];
            $resolvedCount = 0;

            foreach ($recipe->ingredients as $ingredient) {
                $foodId = (int) $ingredient->food_id;
                $position = (int) $ingredient->position;

                /** @var ?FoodNutrient $fn */
                $fn = $foodNutrientsByKey->get("{$foodId}:{$nutrientId}");
                if ($fn instanceof FoodNutrient && $fn->status === FoodNutrient::STATUS_EXACT) {
                    continue;
                }

                $originalStatus = $fn instanceof FoodNutrient
                    ? (string) $fn->status
                    : RecipeNutrientResolutionItem::STATUS_MISSING_RELATION;

                /** @var ?RecipeNutrientResolutionItem $saved */
                $saved = $savedItemsByKey["{$position}:{$foodId}:{$nutrientId}"] ?? null;
                $isResolved = $saved instanceof RecipeNutrientResolutionItem
                    && $saved->resolution_mode === RecipeNutrientResolutionItem::MODE_RESOLVED_EXACT
                    && $latestResolutionValidation?->decision_status === RecipeNutrientResolutionValidation::STATUS_AUTHORIZED;

                if ($isResolved) {
                    $resolvedCount++;
                } else {
                    $unresolvedItems++;
                }
                $totalPendingItems++;

                $items[] = [
                    'position' => $position,
                    'food_id' => $foodId,
                    'food_name' => $ingredient->food->name,
                    'food_source' => $ingredient->food->source,
                    'quantity' => (string) $ingredient->getRawOriginal('quantity'),
                    'unit' => $ingredient->unit,
                    'nutrient_id' => $nutrientId,
                    'original_status' => $originalStatus,
                    'current_resolution' => $saved instanceof RecipeNutrientResolutionItem ? [
                        'resolution_mode' => $saved->resolution_mode,
                        'resolved_amount_per_100g' => $saved->getRawOriginal('resolved_amount_per_100g') !== null
                            ? (string) $saved->getRawOriginal('resolved_amount_per_100g')
                            : null,
                        'source_type' => $saved->source_type,
                        'source_name' => $saved->source_name,
                        'document_reference' => $saved->document_reference,
                        'justification' => $saved->justification,
                        'is_authorized' => $latestResolutionValidation?->decision_status === RecipeNutrientResolutionValidation::STATUS_AUTHORIZED,
                    ] : null,
                    'suggestion' => $suggestionsByKey["{$foodId}:{$nutrientId}"] ?? null,
                ];
            }

            if ($items !== []) {
                $pendingNutrients[] = [
                    'map_code' => $mapping->map_code,
                    'component_name' => $mapping->component_name,
                    'nutrient_id' => $nutrientId,
                    'nutrient_name' => $mapping->nutrient?->name ?? $mapping->component_name,
                    'unit' => $mapping->regulatory_unit,
                    'pending_count' => count($items),
                    'resolved_count' => $resolvedCount,
                    'items' => $items,
                ];
            }
        }

        // Bloco de Açúcares Adicionados (MAP-004)
        $addedSugars = $this->diagnoseAddedSugars($recipe);

        // Outras causas de prontidão (porção / perfil / política)
        $otherReadinessCauses = [];
        if ($latestDeclared instanceof DeclaredNutritionCalculation) {
            foreach ($latestDeclared->causes as $cause) {
                $isHandledComponent = in_array($cause->code, [
                    'REQUIRED_COMPONENT_UNAVAILABLE',
                    'REQUIRED_ENERGY_UNAVAILABLE',
                    'REQUIRED_VD_UNAVAILABLE',
                ], true);
                if (! $isHandledComponent) {
                    $otherReadinessCauses[] = [
                        'scope_key' => $cause->scope_key,
                        'code' => $cause->code,
                        'detail' => $cause->detail,
                    ];
                }
            }
        }

        return [
            'recipe' => [
                'id' => (int) $recipe->id,
                'name' => $recipe->name,
                'yield_value' => (string) $recipe->getRawOriginal('yield_value'),
                'yield_unit' => $recipe->yield_unit,
                'package_net_value' => $recipe->getRawOriginal('package_net_value') !== null
                    ? (string) $recipe->getRawOriginal('package_net_value')
                    : null,
                'package_net_unit' => $recipe->package_net_unit,
            ],
            'declared' => $latestDeclared instanceof DeclaredNutritionCalculation ? [
                'id' => (int) $latestDeclared->id,
                'is_label_ready' => (bool) $latestDeclared->is_label_ready,
                'label_readiness_causes' => $latestDeclared->causes->map(static fn ($c): array => [
                    'scope_key' => $c->scope_key,
                    'code' => $c->code,
                    'detail' => $c->detail,
                ])->values()->all(),
            ] : null,
            'can_recalculate_directly' => $latestServing instanceof ServingDailyValueCalculation,
            'last_portion_context' => $latestServing instanceof ServingDailyValueCalculation ? [
                'portion_value' => (string) $latestServing->getRawOriginal('portion_value'),
                'portion_unit' => $latestServing->portion_unit,
                'household_measure_mode' => $latestServing->household_measure_mode,
                'household_measure' => $latestServing->household_measure,
                'technical_responsible' => $latestServing->portion_validated_by,
            ] : null,
            'latest_resolution' => $latestResolutionVersion instanceof RecipeNutrientResolutionVersion ? [
                'version_id' => (int) $latestResolutionVersion->id,
                'version_number' => (int) $latestResolutionVersion->version_number,
                'registered_by' => $latestResolutionVersion->registered_by,
                'registered_on' => $latestResolutionVersion->registered_on->toDateString(),
                'validation_status' => $latestResolutionValidation?->decision_status,
            ] : null,
            'pending_nutrients' => $pendingNutrients,
            'added_sugars' => $addedSugars,
            'other_readiness_causes' => $otherReadinessCauses,
            'summary' => [
                'total_pending_nutrient_items' => $totalPendingItems,
                'unresolved_nutrient_items' => $unresolvedItems,
                'added_sugars_ready' => $addedSugars['status'] === 'AUTHORIZED',
                'is_label_ready' => (bool) ($latestDeclared?->is_label_ready ?? false),
            ],
        ];
    }

    private function resolveRegulatoryProfile(?ServingDailyValueCalculation $latestServing): ?RegulatoryProfile
    {
        if ($latestServing instanceof ServingDailyValueCalculation) {
            $fromServing = RegulatoryProfile::query()
                ->where('code', $latestServing->regulatory_profile_code)
                ->where('version', $latestServing->regulatory_profile_version)
                ->with(['mappings.nutrient'])
                ->first();
            if ($fromServing instanceof RegulatoryProfile) {
                return $fromServing;
            }
        }

        $pairs = $this->regulatoryReferences->listAvailableReferences();
        $firstId = $pairs[0]['regulatory_profile']['id'] ?? null;

        if ($firstId === null) {
            return null;
        }

        return RegulatoryProfile::query()
            ->with(['mappings.nutrient'])
            ->find($firstId);
    }

    /** @return array<string, mixed> */
    private function diagnoseAddedSugars(Recipe $recipe): array
    {
        $formulation = AddedSugarsFormulation::query()
            ->where('recipe_id', $recipe->id)
            ->with([
                'versions' => fn ($q) => $q->orderByDesc('version_number'),
                'versions.validations' => fn ($q) => $q->orderByDesc('id'),
                'versions.ingredients' => fn ($q) => $q->orderBy('position'),
                'versions.ingredients.evidences' => fn ($q) => $q->orderBy('id'),
            ])
            ->first();

        /** @var ?AddedSugarsFormulationVersion $latestVersion */
        $latestVersion = $formulation?->versions->first();
        /** @var ?AddedSugarsFormulationValidation $latestValidation */
        $latestValidation = $latestVersion?->validations->first();

        $savedByPos = $latestVersion instanceof AddedSugarsFormulationVersion
            ? $latestVersion->ingredients->keyBy('position')
            : collect();

        $allIngredientsAligned = $latestVersion instanceof AddedSugarsFormulationVersion && $recipe->ingredients->isNotEmpty();
        $ingredientsData = [];

        foreach ($recipe->ingredients as $ingredient) {
            $position = (int) $ingredient->position;
            /** @var ?AddedSugarsFormulationIngredient $saved */
            $saved = $savedByPos->get($position);
            $matches = $saved instanceof AddedSugarsFormulationIngredient
                && (int) $saved->food_id === (int) $ingredient->food_id;

            if (! $matches || ! in_array($saved->classification, ['INCLUDED', 'EXCLUDED_NORMATIVE'], true)) {
                $allIngredientsAligned = false;
            }

            $firstEvidence = $matches ? $saved->evidences->first() : null;

            $ingredientsData[] = [
                'position' => $position,
                'food_id' => (int) $ingredient->food_id,
                'food_name' => $ingredient->food->name,
                'food_source' => $ingredient->food->source,
                'quantity' => (string) $ingredient->getRawOriginal('quantity'),
                'unit' => $ingredient->unit,
                'saved' => $matches ? [
                    'ingredient_type' => $saved->ingredient_type,
                    'classification' => $saved->classification,
                    'amount_basis' => $saved->amount_basis,
                    'amount_value' => $saved->getRawOriginal('amount_value') !== null
                        ? (string) $saved->getRawOriginal('amount_value')
                        : null,
                    'exclusion_justification' => $saved->exclusion_justification,
                    'conflict_notes' => $saved->conflict_notes,
                    'source_type' => $firstEvidence?->source_type,
                    'source_name' => $firstEvidence?->source_name,
                    'document_reference' => $firstEvidence?->document_reference,
                ] : null,
            ];
        }

        if (! $latestVersion instanceof AddedSugarsFormulationVersion) {
            $status = 'MISSING_FORMULATION';
        } elseif (! $latestValidation instanceof AddedSugarsFormulationValidation) {
            $status = 'PENDING_VALIDATION';
        } elseif ($latestValidation->decision_status !== 'AUTHORIZED' || ! $allIngredientsAligned) {
            $status = 'NOT_ELIGIBLE';
        } else {
            $status = 'AUTHORIZED';
        }

        return [
            'status' => $status,
            'has_existing' => $latestVersion instanceof AddedSugarsFormulationVersion,
            'latest_version_number' => $latestVersion?->version_number,
            'latest_validation_status' => $latestValidation?->decision_status,
            'ingredients' => $ingredientsData,
        ];
    }
}
