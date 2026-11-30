<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['recipe_id', 'current_version_number'])]
class RecipeNutrientResolution extends Model
{
    public function recipe(): BelongsTo
    {
        return $this->belongsTo(Recipe::class);
    }

    public function versions(): HasMany
    {
        return $this->hasMany(RecipeNutrientResolutionVersion::class, 'resolution_id')
            ->orderBy('version_number');
    }
}
