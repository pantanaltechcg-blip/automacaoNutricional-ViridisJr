<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Http\Requests\StorePortionAuthorizationRequest;
use App\Models\NutritionCalculation;
use App\Services\RegulatoryReferenceService;
use Illuminate\Http\JsonResponse;

class RegulatoryReferenceController extends Controller
{
    public function index(RegulatoryReferenceService $service): JsonResponse
    {
        return response()->json([
            'data' => $service->listAvailableReferences(),
        ]);
    }

    public function storePortionAuthorization(
        NutritionCalculation $nutritionCalculation,
        StorePortionAuthorizationRequest $request,
        RegulatoryReferenceService $service,
    ): JsonResponse {
        /** @var array<string, mixed> $validated */
        $validated = $request->validated();
        $result = $service->authorizePortionAndEnergy($nutritionCalculation, $validated);
        $authorization = $result['portion_authorization'];

        return response()->json([
            'data' => [
                'id' => (int) $authorization->id,
                'nutrition_calculation_id' => (int) $authorization->nutrition_calculation_id,
                'portion_value' => (string) $authorization->portion_value,
                'portion_unit' => $authorization->portion_unit,
                'household_measure_mode' => $authorization->household_measure_mode,
                'household_measure' => $authorization->household_measure,
                'justification' => $authorization->justification,
                'reference_code' => $authorization->reference_code,
                'reference_version' => $authorization->reference_version,
                'reference_source' => $authorization->reference_source,
                'technical_status' => $authorization->technical_status,
                'validated_by' => $authorization->validated_by,
                'validated_on' => (string) $authorization->validated_on,
                'energy_applicabilities_count' => $result['energy_applicabilities_count'],
            ],
        ], 201);
    }
}
