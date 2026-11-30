<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\AddedSugarsFormulation;
use App\Models\Recipe;
use App\Models\RecipeIngredient;
use Illuminate\Contracts\View\View;

class AddedSugarsScreenController extends Controller
{
    public function show(Recipe $recipe): View
    {
        $recipe->load(['ingredients.food']);

        $formulation = AddedSugarsFormulation::query()
            ->where('recipe_id', $recipe->id)
            ->with([
                'versions' => fn ($q) => $q->orderByDesc('version_number'),
                'versions.ingredients.evidences',
                'versions.validations' => fn ($q) => $q->orderByDesc('id'),
            ])
            ->first();

        $latestVersion = $formulation?->versions->first();

        return view('rotulonutri.added-sugars', [
            'recipe' => $recipe,
            'ingredientsData' => $recipe->ingredients
                ->map(static fn (RecipeIngredient $ing): array => [
                    'position' => (int) $ing->position,
                    'food_id' => (int) $ing->food_id,
                    'food_name' => $ing->food?->name ?? "Alimento #{$ing->food_id}",
                    'food_source' => $ing->food?->source ?? '',
                    'quantity' => (string) $ing->quantity,
                    'unit' => $ing->unit,
                ])
                ->values()
                ->all(),
            'latestVersion' => $latestVersion,
        ]);
    }
}
