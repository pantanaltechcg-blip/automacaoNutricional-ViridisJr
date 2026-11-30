<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\Recipe;
use App\Services\RegulatoryPendingDiagnosticsService;
use Illuminate\Contracts\View\View;

class RegulatoryPendingScreenController extends Controller
{
    public function show(
        Recipe $recipe,
        RegulatoryPendingDiagnosticsService $diagnosticsService,
    ): View {
        $diagnostics = $diagnosticsService->diagnose($recipe);

        return view('rotulonutri.regulatory-pending', [
            'recipe' => $recipe,
            'diagnostics' => $diagnostics,
        ]);
    }
}
