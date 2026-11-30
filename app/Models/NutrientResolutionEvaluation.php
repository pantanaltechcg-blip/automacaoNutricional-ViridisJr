<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable([
    'nutrition_calculation_id',
    'resolution_version_id',
    'validation_id',
    'recipe_id',
    'resolution_version_number',
    'validation_status',
    'is_regulatory_eligible',
    'rules_version',
])]
class NutrientResolutionEvaluation extends Model
{
    public const UPDATED_AT = null;

    public const string RULES_VERSION = 'nutrient-resolution-v1';

    protected $attributes = [
        'rules_version' => self::RULES_VERSION,
    ];

    public function nutritionCalculation(): BelongsTo
    {
        return $this->belongsTo(NutritionCalculation::class);
    }

    public function resolutionVersion(): BelongsTo
    {
        return $this->belongsTo(RecipeNutrientResolutionVersion::class, 'resolution_version_id');
    }

    public function validation(): BelongsTo
    {
        return $this->belongsTo(RecipeNutrientResolutionValidation::class, 'validation_id');
    }

    public function nutrients(): HasMany
    {
        return $this->hasMany(NutrientResolutionEvaluationNutrient::class, 'evaluation_id')
            ->orderBy('nutrient_id');
    }

    public function items(): HasMany
    {
        return $this->hasMany(NutrientResolutionEvaluationItem::class, 'evaluation_id')
            ->orderBy('nutrient_id')
            ->orderBy('position');
    }

    public function causes(): HasMany
    {
        return $this->hasMany(NutrientResolutionEvaluationCause::class, 'evaluation_id')
            ->orderBy('id');
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'is_regulatory_eligible' => 'boolean',
        ];
    }
}
