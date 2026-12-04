<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Http\Resources\DeclaredNutritionCalculationResource;
use App\Models\DeclaredNutritionCalculation;
use App\Models\Recipe;
use App\Services\DeclaredNutritionCalculationService;
use App\Services\LabelConfigurationService;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;

class NutritionTableScreenController extends Controller
{
    public function show(
        Recipe $recipe,
        DeclaredNutritionCalculationService $declaredService,
        LabelConfigurationService $labelConfigService,
    ): View {
        $latestDeclared = DeclaredNutritionCalculation::query()
            ->where('source_recipe_id', $recipe->id)
            ->orderByDesc('id')
            ->first();

        $latestDeclaredPayload = null;
        $servingsPerPackageText = '—';

        if ($latestDeclared instanceof DeclaredNutritionCalculation) {
            $loaded = $declaredService->retrieve($latestDeclared);
            $latestDeclaredPayload = (new DeclaredNutritionCalculationResource($loaded))->toArray(new Request);
            $servingsPerPackageText = $labelConfigService->calculateServingsPerPackage($recipe, $loaded) ?? '—';
        }

        return view('rotulonutri.table', [
            'recipe' => $recipe,
            'latestDeclared' => $latestDeclared,
            'latestDeclaredPayload' => $latestDeclaredPayload,
            'servingsPerPackageText' => $servingsPerPackageText,
        ]);
    }
}
