<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\DeclaredNutritionCalculation;
use App\Services\LabelPdfGeneratorService;
use Illuminate\Http\Response;

class LabelPdfController extends Controller
{
    public function download(
        DeclaredNutritionCalculation $declaredNutritionCalculation,
        LabelPdfGeneratorService $pdfService,
    ): Response {
        $result = $pdfService->generate($declaredNutritionCalculation);
        $safeFileName = preg_replace('/[^A-Za-z0-9._-]/', '-', $result['file_name']) ?: 'rotulo-nutricional.pdf';

        return response($result['binary'], 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => "attachment; filename=\"{$safeFileName}\"",
            'Cache-Control' => 'no-store, no-cache, must-revalidate',
        ]);
    }
}
