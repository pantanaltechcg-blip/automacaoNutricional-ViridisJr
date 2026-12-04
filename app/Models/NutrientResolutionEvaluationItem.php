<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'evaluation_id',
    'nutrient_id',
    'position',
    'food_id',
    'original_status',
    'resolution_mode',
    'source_amount_per_100g',
    'contribution_numerator',
    'contribution_denominator',
    'source_type',
    'source_name',
    'document_reference',
    'justification',
])]
class NutrientResolutionEvaluationItem extends Model
{
    public $timestamps = false;

    public function evaluation(): BelongsTo
    {
        return $this->belongsTo(NutrientResolutionEvaluation::class, 'evaluation_id');
    }
}
