<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\DeclaredNutritionCalculation;
use App\Services\LabelConfigurationService;
use Illuminate\Contracts\View\View;

class LabelAssemblyScreenController extends Controller
{
    public function show(
        DeclaredNutritionCalculation $declaredNutritionCalculation,
        LabelConfigurationService $labelConfigService,
    ): View {
        $config = $labelConfigService->retrieveOrBuildDefault($declaredNutritionCalculation);

        return view('rotulonutri.label', [
            'declaredCalculation' => $declaredNutritionCalculation,
            'productName' => $config['product_name'],
            'labelConfig' => $config,
        ]);
    }
}
