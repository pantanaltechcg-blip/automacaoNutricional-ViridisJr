<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'evaluation_id',
    'nutrient_id',
    'nutrient_name',
    'nutrient_unit',
    'total_numerator',
    'total_denominator',
    'reference_numerator',
    'reference_denominator',
    'is_complete',
    'is_regulatory_eligible',
    'resolved_items_count',
])]
class NutrientResolutionEvaluationNutrient extends Model
{
    public $timestamps = false;

    public function evaluation(): BelongsTo
    {
        return $this->belongsTo(NutrientResolutionEvaluation::class, 'evaluation_id');
    }

    public function nutrient(): BelongsTo
    {
        return $this->belongsTo(Nutrient::class);
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'is_complete' => 'boolean',
            'is_regulatory_eligible' => 'boolean',
        ];
    }
}
