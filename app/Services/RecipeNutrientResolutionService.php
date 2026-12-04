<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\FoodNutrient;
use App\Models\Recipe;
use App\Models\RecipeIngredient;
use App\Models\RecipeNutrientResolution;
use App\Models\RecipeNutrientResolutionItem;
use App\Models\RecipeNutrientResolutionValidation;
use App\Models\RecipeNutrientResolutionVersion;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class RecipeNutrientResolutionService
{
    /**
     * @param  array{
     *   normative_source: string,
     *   normative_version: string,
     *   registered_by: string,
     *   registered_on: string,
     *   change_reason?: ?string,
     *   items: list<array{
     *     position: int,
     *     food_id: int,
     *     nutrient_id: int,
     *     resolution_mode: string,
     *     resolved_amount_per_100g?: ?string,
     *     source_type?: ?string,
     *     source_name?: ?string,
     *     document_reference?: ?string,
     *     justification?: ?string,
     *     recorded_by?: ?string,
     *     recorded_on?: ?string
     *   }>
     * }  $input
     */
    public function createVersion(Recipe $recipe, array $input): RecipeNutrientResolution
    {
        return DB::transaction(function () use ($recipe, $input): RecipeNutrientResolution {
            $this->useRepeatableReadIsolation();

            $ingredientsByPosition = $recipe->ingredients()
                ->orderBy('position')
                ->get()
                ->keyBy('position');

            $foodIds = $ingredientsByPosition->pluck('food_id')->unique()->values();
            $nutrientIds = collect($input['items'])->pluck('nutrient_id')->unique()->values();

            $foodNutrientsByKey = FoodNutrient::query()
                ->whereIn('food_id', $foodIds)
                ->whereIn('nutrient_id', $nutrientIds)
                ->get()
                ->keyBy(static fn (FoodNutrient $fn): string => "{$fn->food_id}:{$fn->nutrient_id}");

            $validatedItems = [];
            $seenKeys = [];

            foreach ($input['items'] as $idx => $item) {
                $position = (int) $item['position'];
                $foodId = (int) $item['food_id'];
                $nutrientId = (int) $item['nutrient_id'];
                $dedupKey = "{$position}:{$nutrientId}";

                if (isset($seenKeys[$dedupKey])) {
                    throw ValidationException::withMessages([
                        "items.{$idx}.nutrient_id" => 'Não é permitido duplicar o mesmo ingrediente e nutriente na resolução.',
                    ]);
                }
                $seenKeys[$dedupKey] = true;

                /** @var ?RecipeIngredient $ingredient */
                $ingredient = $ingredientsByPosition->get($position);
                if (! $ingredient instanceof RecipeIngredient || (int) $ingredient->food_id !== $foodId) {
                    throw ValidationException::withMessages([
                        "items.{$idx}.position" => 'O ingrediente informado não corresponde à composição atual desta receita.',
                    ]);
                }

                /** @var ?FoodNutrient $foodNutrient */
                $foodNutrient = $foodNutrientsByKey->get("{$foodId}:{$nutrientId}");
                if ($foodNutrient instanceof FoodNutrient && $foodNutrient->status === FoodNutrient::STATUS_EXACT) {
                    throw ValidationException::withMessages([
                        "items.{$idx}.nutrient_id" => 'Nutrientes já exatos na base de alimentos não podem ser sobrescritos por resolução técnica.',
                    ]);
                }

                $originalStatus = $foodNutrient instanceof FoodNutrient
                    ? (string) $foodNutrient->status
                    : RecipeNutrientResolutionItem::STATUS_MISSING_RELATION;

                $mode = (string) $item['resolution_mode'];
                $amount = null;
                $sourceType = null;
                $sourceName = null;
                $documentReference = null;
                $justification = isset($item['justification']) ? trim((string) $item['justification']) : '';
                $justification = $justification === '' ? null : $justification;

                if ($mode === RecipeNutrientResolutionItem::MODE_RESOLVED_EXACT) {
                    $rawAmount = isset($item['resolved_amount_per_100g'])
                        ? trim((string) $item['resolved_amount_per_100g'])
                        : '';

                    if ($rawAmount === '' || ! preg_match('/^\d{1,5}(?:\.\d{1,2})?$/', $rawAmount)) {
                        throw ValidationException::withMessages([
                            "items.{$idx}.resolved_amount_per_100g" => 'Informe um valor numérico não negativo (até 2 casas decimais) por 100 g/ml.',
                        ]);
                    }

                    $amount = number_format((float) $rawAmount, 2, '.', '');
                    $sourceType = isset($item['source_type']) ? trim((string) $item['source_type']) : '';
                    $sourceName = isset($item['source_name']) ? trim((string) $item['source_name']) : '';
                    $documentReference = isset($item['document_reference']) ? trim((string) $item['document_reference']) : '';

                    if ($sourceType === '' || $sourceName === '' || $documentReference === '') {
                        throw ValidationException::withMessages([
                            "items.{$idx}.source_name" => 'Toda resolução técnica exige tipo de evidência, nome da fonte e referência documental.',
                        ]);
                    }

                    $isZero = (float) $amount === 0.0;
                    if (($originalStatus !== RecipeNutrientResolutionItem::STATUS_MISSING_RELATION || $isZero) && $justification === null) {
                        throw ValidationException::withMessages([
                            "items.{$idx}.justification" => 'Informe justificativa técnica obrigatória ao resolver estado qualitativo (NA/Tr/Ausente) ou declarar valor zero.',
                        ]);
                    }
                }

                $validatedItems[] = [
                    'position' => $position,
                    'food_id' => $foodId,
                    'nutrient_id' => $nutrientId,
                    'original_status' => $originalStatus,
                    'resolution_mode' => $mode,
                    'resolved_amount_per_100g' => $amount,
                    'source_type' => $sourceType,
                    'source_name' => $sourceName,
                    'document_reference' => $documentReference,
                    'justification' => $justification,
                    'recorded_by' => trim((string) ($item['recorded_by'] ?? $input['registered_by'])),
                    'recorded_on' => trim((string) ($item['recorded_on'] ?? $input['registered_on'])),
                ];
            }

            $resolution = RecipeNutrientResolution::query()
                ->where('recipe_id', $recipe->getKey())
                ->lockForUpdate()
                ->first();

            if ($resolution instanceof RecipeNutrientResolution) {
                $nextVersionNumber = (int) $resolution->current_version_number + 1;
                $resolution->update(['current_version_number' => $nextVersionNumber]);
            } else {
                $nextVersionNumber = 1;
                $resolution = RecipeNutrientResolution::query()->create([
                    'recipe_id' => (int) $recipe->getKey(),
                    'current_version_number' => 1,
                ]);
            }

            $version = RecipeNutrientResolutionVersion::query()->create([
                'resolution_id' => (int) $resolution->getKey(),
                'recipe_id' => (int) $recipe->getKey(),
                'version_number' => $nextVersionNumber,
                'normative_source' => trim($input['normative_source']),
                'normative_version' => trim($input['normative_version']),
                'registered_by' => trim($input['registered_by']),
                'registered_on' => trim($input['registered_on']),
                'change_reason' => isset($input['change_reason']) && trim((string) $input['change_reason']) !== ''
                    ? trim((string) $input['change_reason'])
                    : null,
            ]);

            foreach ($validatedItems as $itemData) {
                RecipeNutrientResolutionItem::query()->create([
                    'resolution_version_id' => (int) $version->getKey(),
                    ...$itemData,
                ]);
            }

            return $this->loadResolution($resolution);
        });
    }

    /**
     * @param  array{
     *   decision_status: string,
     *   normative_source: string,
     *   normative_version: string,
     *   evidence_type: string,
     *   evidence_reference: string,
     *   evidence_source: string,
     *   evidence_version: string,
     *   evidence_scope: string,
     *   validated_by: string,
     *   validated_on: string,
     *   notes?: ?string
     * }  $input
     */
    public function recordValidation(
        RecipeNutrientResolutionVersion $version,
        array $input,
    ): RecipeNutrientResolutionValidation {
        return DB::transaction(function () use ($version, $input): RecipeNutrientResolutionValidation {
            $this->useRepeatableReadIsolation();

            $expectedScope = $this->expectedValidationScope($version);
            if (trim($input['evidence_scope']) !== $expectedScope) {
                throw ValidationException::withMessages([
                    'evidence_scope' => "O escopo da evidência deve corresponder exatamente a {$expectedScope}.",
                ]);
            }

            return RecipeNutrientResolutionValidation::query()->create([
                'resolution_version_id' => (int) $version->getKey(),
                'decision_status' => $input['decision_status'],
                'normative_source' => trim($input['normative_source']),
                'normative_version' => trim($input['normative_version']),
                'evidence_type' => trim($input['evidence_type']),
                'evidence_reference' => trim($input['evidence_reference']),
                'evidence_source' => trim($input['evidence_source']),
                'evidence_version' => trim($input['evidence_version']),
                'evidence_scope' => $expectedScope,
                'validated_by' => trim($input['validated_by']),
                'validated_on' => trim($input['validated_on']),
                'notes' => isset($input['notes']) && trim((string) $input['notes']) !== ''
                    ? trim((string) $input['notes'])
                    : null,
            ]);
        });
    }

    public function retrieveForRecipe(Recipe $recipe): ?RecipeNutrientResolution
    {
        $resolution = RecipeNutrientResolution::query()
            ->where('recipe_id', $recipe->getKey())
            ->first();

        if (! $resolution instanceof RecipeNutrientResolution) {
            return null;
        }

        return $this->loadResolution($resolution);
    }

    public function expectedValidationScope(RecipeNutrientResolutionVersion $version): string
    {
        return "recipe:{$version->recipe_id}/nutrient-resolution:v{$version->version_number}";
    }

    /**
     * Busca a resolução técnica autorizada mais recente para cada par (food_id, nutrient_id)
     * em receitas do histórico, para sugestão explícita (opt-in) ao responsável técnico.
     *
     * @param  list<int>  $foodIds
     * @param  list<int>  $nutrientIds
     * @return array<string, array{
     *   resolved_amount_per_100g: string,
     *   source_type: string,
     *   source_name: string,
     *   document_reference: string,
     *   justification: ?string,
     *   from_recipe_id: int,
     *   validated_by: string,
     *   validated_on: string
     * }>
     */
    public function findLatestAuthorizedSuggestions(array $foodIds, array $nutrientIds, ?int $excludeRecipeId = null): array
    {
        if ($foodIds === [] || $nutrientIds === []) {
            return [];
        }

        $query = RecipeNutrientResolutionItem::query()
            ->whereIn('food_id', $foodIds)
            ->whereIn('nutrient_id', $nutrientIds)
            ->where('resolution_mode', RecipeNutrientResolutionItem::MODE_RESOLVED_EXACT)
            ->with(['version.validations'])
            ->orderByDesc('id');

        if ($excludeRecipeId !== null) {
            $query->whereHas('version', static fn ($q) => $q->where('recipe_id', '!=', $excludeRecipeId));
        }

        $suggestions = [];

        foreach ($query->get() as $item) {
            $key = "{$item->food_id}:{$item->nutrient_id}";
            if (isset($suggestions[$key])) {
                continue;
            }

            $version = $item->version;
            if (! $version instanceof RecipeNutrientResolutionVersion) {
                continue;
            }

            /** @var ?RecipeNutrientResolutionValidation $latestValidation */
            $latestValidation = $version->validations->sortByDesc('id')->first();
            if (
                ! $latestValidation instanceof RecipeNutrientResolutionValidation
                || $latestValidation->decision_status !== RecipeNutrientResolutionValidation::STATUS_AUTHORIZED
            ) {
                continue;
            }

            $suggestions[$key] = [
                'resolved_amount_per_100g' => (string) $item->getRawOriginal('resolved_amount_per_100g'),
                'source_type' => (string) $item->source_type,
                'source_name' => (string) $item->source_name,
                'document_reference' => (string) $item->document_reference,
                'justification' => $item->justification,
                'from_recipe_id' => (int) $version->recipe_id,
                'validated_by' => (string) $latestValidation->validated_by,
                'validated_on' => (string) $latestValidation->validated_on->toDateString(),
            ];
        }

        return $suggestions;
    }

    private function loadResolution(RecipeNutrientResolution $resolution): RecipeNutrientResolution
    {
        return $resolution->load([
            'versions' => fn ($q) => $q->orderBy('version_number'),
            'versions.validations' => fn ($q) => $q->orderBy('id'),
            'versions.items' => fn ($q) => $q->orderBy('position')->orderBy('nutrient_id'),
            'versions.items.food',
            'versions.items.nutrient',
        ]);
    }

    private function useRepeatableReadIsolation(): void
    {
        if (DB::connection()->getDriverName() === 'pgsql' && DB::transactionLevel() === 1) {
            DB::statement('SET TRANSACTION ISOLATION LEVEL REPEATABLE READ');
        }
    }
}
