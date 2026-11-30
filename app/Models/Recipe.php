<?php

namespace App\Models;

use Database\Factories\RecipeFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

#[Fillable(['name', 'yield_value', 'yield_unit', 'package_net_value', 'package_net_unit'])]
class Recipe extends Model
{
    /** @use HasFactory<RecipeFactory> */
    use HasFactory;

    /** @var array<string, mixed> */
    protected $attributes = [
        'package_net_value' => null,
        'package_net_unit' => null,
    ];

    public function ingredients(): HasMany
    {
        return $this->hasMany(RecipeIngredient::class)->orderBy('position');
    }

    public function nutritionCalculations(): HasMany
    {
        return $this->hasMany(NutritionCalculation::class)->orderByDesc('id');
    }

    public function declaredNutritionCalculations(): HasMany
    {
        return $this->hasMany(DeclaredNutritionCalculation::class, 'source_recipe_id')->orderByDesc('id');
    }

    public function addedSugarsFormulation(): HasOne
    {
        return $this->hasOne(AddedSugarsFormulation::class);
    }
}
