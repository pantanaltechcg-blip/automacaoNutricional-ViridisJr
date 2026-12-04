<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreRecipeRequest;
use App\Http\Requests\UpdateRecipeRequest;
use App\Models\Recipe;
use App\Models\RecipeIngredient;
use App\Services\RecipeService;
use Illuminate\Http\JsonResponse;

class RecipeController extends Controller
{
    public function index(RecipeService $recipeService): JsonResponse
    {
        $paginator = $recipeService->paginate();

        return response()->json([
            'data' => collect($paginator->items())->map(static function (Recipe $recipe): array {
                $latestDeclared = $recipe->declaredNutritionCalculations->first();

                return [
                    'id' => (int) $recipe->id,
                    'name' => $recipe->name,
                    'yield_value' => (string) $recipe->yield_value,
                    'yield_unit' => $recipe->yield_unit,
                    'package_net_value' => $recipe->package_net_value !== null ? (string) $recipe->package_net_value : null,
                    'package_net_unit' => $recipe->package_net_unit,
                    'ingredients_count' => (int) ($recipe->ingredients_count ?? 0),
                    'latest_declared_id' => $latestDeclared?->id,
                    'latest_declared_ready' => $latestDeclared ? (bool) $latestDeclared->is_label_ready : null,
                    'updated_at' => $recipe->updated_at?->toIso8601String(),
                ];
            })->all(),
            'meta' => [
                'current_page' => $paginator->currentPage(),
                'last_page' => $paginator->lastPage(),
                'per_page' => $paginator->perPage(),
                'total' => $paginator->total(),
            ],
        ]);
    }

    public function store(
        StoreRecipeRequest $request,
        RecipeService $recipeService,
    ): JsonResponse {
        $recipe = $recipeService->create($request->validated());

        return $this->recipeResponse($recipe);
    }

    public function update(
        UpdateRecipeRequest $request,
        Recipe $recipe,
        RecipeService $recipeService,
    ): JsonResponse {
        $recipe = $recipeService->update($recipe, $request->validated());

        return $this->recipeResponse($recipe);
    }

    public function show(Recipe $recipe, RecipeService $recipeService): JsonResponse
    {
        return $this->recipeResponse($recipeService->retrieve($recipe));
    }

    private function recipeResponse(Recipe $recipe): JsonResponse
    {
        $data = [
            'id' => $recipe->id,
            'name' => $recipe->name,
            'yield_value' => $recipe->yield_value,
            'yield_unit' => $recipe->yield_unit,
            'ingredients' => $recipe->ingredients
                ->map(static fn (RecipeIngredient $ingredient): array => [
                    'food_id' => $ingredient->food_id,
                    'quantity' => $ingredient->quantity,
                    'unit' => $ingredient->unit,
                    'position' => $ingredient->position,
                ])
                ->all(),
        ];

        if ($recipe->package_net_value !== null && $recipe->package_net_unit !== null) {
            $data['package_net_value'] = (string) $recipe->package_net_value;
            $data['package_net_unit'] = $recipe->package_net_unit;
        }

        return response()->json(['data' => $data]);
    }
}
