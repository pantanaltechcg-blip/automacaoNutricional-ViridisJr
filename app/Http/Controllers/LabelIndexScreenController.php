<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\DeclaredNutritionCalculation;
use App\Services\LabelExecutionListingService;
use App\Services\LabelExecutionPreviewPresenter;
use Illuminate\Contracts\View\View;

class LabelIndexScreenController extends Controller
{
    public function index(
        LabelExecutionListingService $listingService,
        LabelExecutionPreviewPresenter $presenter,
    ): View {
        $calculations = $listingService->paginate();
        $previews = $calculations->getCollection()
            ->mapWithKeys(static fn (DeclaredNutritionCalculation $calculation): array => [
                $calculation->id => $presenter->present($calculation),
            ]);

        return view('rotulonutri.labels', [
            'calculations' => $calculations,
            'previews' => $previews,
        ]);
    }
}
