<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Http\Requests\StoreNutrientResolutionEvaluationRequest;
use App\Http\Requests\StoreNutrientResolutionValidationRequest;
use App\Http\Requests\StoreRecipeNutrientResolutionRequest;
use App\Http\Resources\DeclaredNutritionCalculationResource;
use App\Http\Resources\NutrientResolutionEvaluationResource;
use App\Http\Resources\RecipeNutrientResolutionResource;
use App\Models\NutritionCalculation;
use App\Models\Recipe;
use App\Models\RecipeNutrientResolution;
use App\Models\RecipeNutrientResolutionVersion;
use App\Services\NutrientResolutionEvaluationService;
use App\Services\RecipeNutrientResolutionService;
use App\Services\RecipeRegulatoryRecalculationService;
use App\Services\RegulatoryPendingDiagnosticsService;
use Illuminate\Http\JsonResponse;

class RecipeNutrientResolutionController extends Controller
{
    public function diagnostics(
        Recipe $recipe,
        RegulatoryPendingDiagnosticsService $diagnosticsService,
    ): JsonResponse {
        return response()->json([
            'data' => $diagnosticsService->diagnose($recipe),
        ]);
    }

    public function show(
        Recipe $recipe,
        RecipeNutrientResolutionService $service,
    ): JsonResponse|RecipeNutrientResolutionResource {
        $resolution = $service->retrieveForRecipe($recipe);

        if (! $resolution instanceof RecipeNutrientResolution) {
            return response()->json(['data' => null], 200);
        }

        return new RecipeNutrientResolutionResource($resolution);
    }

    public function store(
        Recipe $recipe,
        StoreRecipeNutrientResolutionRequest $request,
        RecipeNutrientResolutionService $service,
    ): JsonResponse {
        $resolution = $service->createVersion($recipe, $request->validated());

        return (new RecipeNutrientResolutionResource($resolution))
            ->response()
            ->setStatusCode(201);
    }

    public function storeValidation(
        RecipeNutrientResolutionVersion $version,
        StoreNutrientResolutionValidationRequest $request,
        RecipeNutrientResolutionService $service,
    ): JsonResponse {
        $validation = $service->recordValidation($version, $request->validated());

        return response()->json([
            'data' => [
                'id' => (int) $validation->id,
                'resolution_version_id' => (int) $validation->resolution_version_id,
                'decision_status' => $validation->decision_status,
                'evidence_scope' => $validation->evidence_scope,
                'validated_by' => $validation->validated_by,
                'validated_on' => $validation->validated_on->toDateString(),
            ],
        ], 201);
    }

    public function storeEvaluation(
        NutritionCalculation $nutritionCalculation,
        StoreNutrientResolutionEvaluationRequest $request,
        NutrientResolutionEvaluationService $service,
    ): JsonResponse {
        /** @var array{resolution_version_id: int} $validated */
        $validated = $request->validated();
        $evaluation = $service->create($nutritionCalculation, (int) $validated['resolution_version_id']);

        return (new NutrientResolutionEvaluationResource($evaluation))
            ->response()
            ->setStatusCode(201);
    }

    public function recalculate(
        Recipe $recipe,
        RecipeRegulatoryRecalculationService $recalculationService,
    ): JsonResponse {
        $declared = $recalculationService->recalculate($recipe);

        return (new DeclaredNutritionCalculationResource($declared))
            ->response()
            ->setStatusCode(201);
    }
}
