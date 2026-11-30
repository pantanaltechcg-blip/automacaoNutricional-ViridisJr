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
    'cause_code',
    'detail',
])]
class NutrientResolutionEvaluationCause extends Model
{
    public $timestamps = false;

    public function evaluation(): BelongsTo
    {
        return $this->belongsTo(NutrientResolutionEvaluation::class, 'evaluation_id');
    }
}
