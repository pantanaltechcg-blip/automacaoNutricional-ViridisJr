<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\FoodNutrient;
use App\Models\NutrientResolutionEvaluation;
use App\Models\NutrientResolutionEvaluationCause;
use App\Models\NutrientResolutionEvaluationItem;
use App\Models\NutrientResolutionEvaluationNutrient;
use App\Models\NutritionCalculation;
use App\Models\NutritionCalculationIngredient;
use App\Models\NutritionCalculationNutrient;
use App\Models\RecipeNutrientResolutionItem;
use App\Models\RecipeNutrientResolutionValidation;
use App\Models\RecipeNutrientResolutionVersion;
use Brick\Math\BigRational;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class NutrientResolutionEvaluationService
{
    public function __construct(
        private NutritionCalculationArithmetic $arithmetic,
        private RecipeNutrientResolutionService $resolutionService,
    ) {}

    public function create(
        NutritionCalculation $calculation,
        int $resolutionVersionId,
    ): NutrientResolutionEvaluation {
        return DB::transaction(function () use ($calculation, $resolutionVersionId): NutrientResolutionEvaluation {
            $this->useRepeatableReadIsolation();

            $source = NutritionCalculation::query()
                ->with([
                    'ingredients' => fn ($q) => $q->orderBy('position'),
                    'nutrients' => fn ($q) => $q->orderBy('nutrient_id'),
                    'nutrients.contributions.ingredient',
                ])
                ->findOrFail($calculation->getKey());

            $version = RecipeNutrientResolutionVersion::query()
                ->with([
                    'items' => fn ($q) => $q->orderBy('position')->orderBy('nutrient_id'),
                    'validations' => fn ($q) => $q->orderBy('id'),
                ])
                ->findOrFail($resolutionVersionId);

            if ((int) $version->recipe_id !== (int) $source->recipe_id) {
                throw ValidationException::withMessages([
                    'resolution_version_id' => 'A versão de resolução técnica informada pertence a outra receita.',
                ]);
            }

            /** @var ?RecipeNutrientResolutionValidation $latestValidation */
            $latestValidation = $version->validations->sortByDesc('id')->first();
            $expectedScope = $this->resolutionService->expectedValidationScope($version);

            $validationAuthorized = $latestValidation instanceof RecipeNutrientResolutionValidation
                && $latestValidation->decision_status === RecipeNutrientResolutionValidation::STATUS_AUTHORIZED
                && trim($latestValidation->evidence_reference) !== ''
                && trim($latestValidation->evidence_source) !== ''
                && trim($latestValidation->evidence_scope) === $expectedScope
                && trim($latestValidation->validated_by) !== '';

            $rootCauses = [];
            if (! $latestValidation instanceof RecipeNutrientResolutionValidation) {
                $rootCauses[] = [
                    'nutrient_id' => null,
                    'position' => null,
                    'cause_code' => 'VALIDATION_MISSING',
                    'detail' => 'A versão de resolução técnica ainda não possui validação registrada.',
                ];
            } elseif (! $validationAuthorized) {
                $rootCauses[] = [
                    'nutrient_id' => null,
                    'position' => null,
                    'cause_code' => 'VALIDATION_NOT_AUTHORIZED',
                    'detail' => "Validação técnica com status {$latestValidation->decision_status} ou evidência incompleta.",
                ];
            }

            $ingredientsByPosition = $source->ingredients->keyBy('position');
            $nutrientsById = $source->nutrients->keyBy('nutrient_id');
            $itemsByKey = $version->items->keyBy(
                static fn (RecipeNutrientResolutionItem $item): string => "{$item->nutrient_id}:{$item->position}",
            );

            $targetNutrientIds = $version->items
                ->pluck('nutrient_id')
                ->map(static fn (mixed $id): int => (int) $id)
                ->unique()
                ->sort()
                ->values();

            $yieldValue = (string) $source->getRawOriginal('yield_value');
            $nutrientRows = [];
            $itemRows = [];
            $causes = $rootCauses;
            $anyEligibleNutrient = false;

            foreach ($targetNutrientIds as $nutrientId) {
                /** @var ?NutritionCalculationNutrient $calcNutrient */
                $calcNutrient = $nutrientsById->get($nutrientId);
                if (! $calcNutrient instanceof NutritionCalculationNutrient) {
                    $causes[] = [
                        'nutrient_id' => $nutrientId,
                        'position' => null,
                        'cause_code' => 'NUTRIENT_NOT_IN_CALCULATION',
                        'detail' => 'O nutriente resolvido não está presente na execução nutricional base.',
                    ];

                    continue;
                }

                $runningTotal = BigRational::zero();
                $hasNumericContribution = false;
                $nutrientComplete = $calcNutrient->contributions->isNotEmpty();
                $resolvedItemsCount = 0;

                foreach ($calcNutrient->contributions->sortBy(static fn ($c): int => (int) $c->ingredient->position) as $contribution) {
                    /** @var NutritionCalculationIngredient $calcIngredient */
                    $calcIngredient = $contribution->ingredient;
                    $position = (int) $calcIngredient->position;
                    $foodId = (int) $calcIngredient->food_id;
                    $quantity = (string) $calcIngredient->getRawOriginal('quantity');

                    if (! $contribution->is_missing_relation && $contribution->input_status === FoodNutrient::STATUS_EXACT) {
                        $val = $this->arithmetic->fromRatio(
                            (string) $contribution->getRawOriginal('value_numerator'),
                            (string) $contribution->getRawOriginal('value_denominator'),
                        );
                        $runningTotal = $this->arithmetic->addRationals($runningTotal, $val);
                        $hasNumericContribution = true;

                        continue;
                    }

                    $expectedOriginalStatus = $contribution->is_missing_relation
                        ? RecipeNutrientResolutionItem::STATUS_MISSING_RELATION
                        : (string) $contribution->input_status;

                    /** @var ?RecipeNutrientResolutionItem $resItem */
                    $resItem = $itemsByKey->get("{$nutrientId}:{$position}");

                    if (! $resItem instanceof RecipeNutrientResolutionItem) {
                        $nutrientComplete = false;
                        $causes[] = [
                            'nutrient_id' => $nutrientId,
                            'position' => $position,
                            'cause_code' => 'UNRESOLVED_INGREDIENT_CONTRIBUTION',
                            'detail' => "Ingrediente na posição {$position} ainda não possui resolução técnica para {$calcNutrient->nutrient_name}.",
                        ];

                        continue;
                    }

                    if ((int) $resItem->food_id !== $foodId) {
                        $nutrientComplete = false;
                        $causes[] = [
                            'nutrient_id' => $nutrientId,
                            'position' => $position,
                            'cause_code' => 'INGREDIENT_SNAPSHOT_MISMATCH',
                            'detail' => "Alimento na posição {$position} diverge do snapshot da execução nutricional base.",
                        ];

                        continue;
                    }

                    if (
                        $resItem->resolution_mode !== RecipeNutrientResolutionItem::MODE_RESOLVED_EXACT
                        || $resItem->getRawOriginal('resolved_amount_per_100g') === null
                    ) {
                        $nutrientComplete = false;
                        $itemRows[] = [
                            'nutrient_id' => $nutrientId,
                            'position' => $position,
                            'food_id' => $foodId,
                            'original_status' => $expectedOriginalStatus,
                            'resolution_mode' => $resItem->resolution_mode,
                            'source_amount_per_100g' => null,
                            'contribution_numerator' => null,
                            'contribution_denominator' => null,
                            'source_type' => $resItem->source_type,
                            'source_name' => $resItem->source_name,
                            'document_reference' => $resItem->document_reference,
                            'justification' => $resItem->justification,
                        ];
                        $causes[] = [
                            'nutrient_id' => $nutrientId,
                            'position' => $position,
                            'cause_code' => 'RESOLUTION_KEPT_UNRESOLVED',
                            'detail' => "Ingrediente na posição {$position} mantido como pendente para {$calcNutrient->nutrient_name}.",
                        ];

                        continue;
                    }

                    $amountPer100g = (string) $resItem->getRawOriginal('resolved_amount_per_100g');
                    $contribRational = $this->arithmetic->multiplyAndDivide($quantity, $amountPer100g, '100');
                    $contribRatio = $this->arithmetic->ratio($contribRational);
                    $runningTotal = $this->arithmetic->addRationals($runningTotal, $contribRational);
                    $hasNumericContribution = true;
                    $resolvedItemsCount++;

                    $itemRows[] = [
                        'nutrient_id' => $nutrientId,
                        'position' => $position,
                        'food_id' => $foodId,
                        'original_status' => $expectedOriginalStatus,
                        'resolution_mode' => $resItem->resolution_mode,
                        'source_amount_per_100g' => $amountPer100g,
                        'contribution_numerator' => $contribRatio['numerator'],
                        'contribution_denominator' => $contribRatio['denominator'],
                        'source_type' => $resItem->source_type,
                        'source_name' => $resItem->source_name,
                        'document_reference' => $resItem->document_reference,
                        'justification' => $resItem->justification,
                    ];
                }

                // Verifica também se a versão continha item para posição inexistente no snapshot 003
                foreach ($version->items->where('nutrient_id', $nutrientId) as $verItem) {
                    if (! $ingredientsByPosition->has((int) $verItem->position)) {
                        $nutrientComplete = false;
                        $causes[] = [
                            'nutrient_id' => $nutrientId,
                            'position' => (int) $verItem->position,
                            'cause_code' => 'EXTRA_RESOLUTION_POSITION',
                            'detail' => "Resolução referencia posição {$verItem->position} inexistente no cálculo base.",
                        ];
                    }
                }

                $totalRatio = $hasNumericContribution ? $this->arithmetic->ratio($runningTotal) : null;
                $referenceRatio = $totalRatio !== null
                    ? $this->arithmetic->ratio(
                        $this->arithmetic->normalizeRatio(
                            $totalRatio['numerator'],
                            $totalRatio['denominator'],
                            $yieldValue,
                        ),
                    )
                    : null;

                $nutrientEligible = $validationAuthorized
                    && $nutrientComplete
                    && $totalRatio !== null
                    && $referenceRatio !== null;

                if ($nutrientEligible) {
                    $anyEligibleNutrient = true;
                }

                $nutrientRows[] = [
                    'nutrient_id' => $nutrientId,
                    'nutrient_name' => $calcNutrient->nutrient_name,
                    'nutrient_unit' => $calcNutrient->nutrient_unit,
                    'total_numerator' => $totalRatio['numerator'] ?? null,
                    'total_denominator' => $totalRatio['denominator'] ?? null,
                    'reference_numerator' => $referenceRatio['numerator'] ?? null,
                    'reference_denominator' => $referenceRatio['denominator'] ?? null,
                    'is_complete' => $nutrientComplete,
                    'is_regulatory_eligible' => $nutrientEligible,
                    'resolved_items_count' => $resolvedItemsCount,
                ];
            }

            $evaluation = NutrientResolutionEvaluation::query()->create([
                'nutrition_calculation_id' => (int) $source->getKey(),
                'resolution_version_id' => (int) $version->getKey(),
                'validation_id' => $latestValidation?->getKey(),
                'recipe_id' => (int) $source->recipe_id,
                'resolution_version_number' => (int) $version->version_number,
                'validation_status' => $latestValidation?->decision_status,
                'is_regulatory_eligible' => $validationAuthorized && $anyEligibleNutrient,
                'rules_version' => NutrientResolutionEvaluation::RULES_VERSION,
            ]);

            foreach ($nutrientRows as $row) {
                NutrientResolutionEvaluationNutrient::query()->create([
                    'evaluation_id' => (int) $evaluation->getKey(),
                    ...$row,
                ]);
            }

            foreach ($itemRows as $row) {
                NutrientResolutionEvaluationItem::query()->create([
                    'evaluation_id' => (int) $evaluation->getKey(),
                    ...$row,
                ]);
            }

            foreach ($causes as $cause) {
                NutrientResolutionEvaluationCause::query()->create([
                    'evaluation_id' => (int) $evaluation->getKey(),
                    ...$cause,
                ]);
            }

            return $this->retrieve($evaluation);
        });
    }

    public function retrieve(NutrientResolutionEvaluation $evaluation): NutrientResolutionEvaluation
    {
        return NutrientResolutionEvaluation::query()
            ->with([
                'nutrients' => fn ($q) => $q->orderBy('nutrient_id'),
                'items' => fn ($q) => $q->orderBy('nutrient_id')->orderBy('position'),
                'causes' => fn ($q) => $q->orderBy('id'),
            ])
            ->findOrFail($evaluation->getKey());
    }

    private function useRepeatableReadIsolation(): void
    {
        if (DB::connection()->getDriverName() === 'pgsql' && DB::transactionLevel() === 1) {
            DB::statement('SET TRANSACTION ISOLATION LEVEL REPEATABLE READ');
        }
    }
}
