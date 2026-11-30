<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Http\Requests\UpsertLabelConfigurationRequest;
use App\Models\DeclaredNutritionCalculation;
use App\Services\LabelConfigurationService;
use Illuminate\Http\JsonResponse;

class LabelConfigurationController extends Controller
{
    public function show(
        DeclaredNutritionCalculation $declaredNutritionCalculation,
        LabelConfigurationService $service,
    ): JsonResponse {
        return response()->json([
            'data' => $service->retrieveOrBuildDefault($declaredNutritionCalculation),
        ]);
    }

    public function upsert(
        DeclaredNutritionCalculation $declaredNutritionCalculation,
        UpsertLabelConfigurationRequest $request,
        LabelConfigurationService $service,
    ): JsonResponse {
        /** @var array<string, mixed> $validated */
        $validated = $request->validated();

        return response()->json([
            'data' => $service->upsert($declaredNutritionCalculation, $validated),
        ]);
    }
}
