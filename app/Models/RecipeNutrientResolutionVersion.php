<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable([
    'resolution_id',
    'recipe_id',
    'version_number',
    'normative_source',
    'normative_version',
    'registered_by',
    'registered_on',
    'change_reason',
])]
class RecipeNutrientResolutionVersion extends Model
{
    public const UPDATED_AT = null;

    public function resolution(): BelongsTo
    {
        return $this->belongsTo(RecipeNutrientResolution::class, 'resolution_id');
    }

    public function recipe(): BelongsTo
    {
        return $this->belongsTo(Recipe::class);
    }

    public function items(): HasMany
    {
        return $this->hasMany(RecipeNutrientResolutionItem::class, 'resolution_version_id')
            ->orderBy('position')
            ->orderBy('nutrient_id');
    }

    public function validations(): HasMany
    {
        return $this->hasMany(RecipeNutrientResolutionValidation::class, 'resolution_version_id')
            ->orderByDesc('id');
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'registered_on' => 'date:Y-m-d',
        ];
    }
}
