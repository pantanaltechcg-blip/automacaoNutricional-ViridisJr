<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'resolution_version_id',
    'position',
    'food_id',
    'nutrient_id',
    'original_status',
    'resolution_mode',
    'resolved_amount_per_100g',
    'source_type',
    'source_name',
    'document_reference',
    'justification',
    'recorded_by',
    'recorded_on',
])]
class RecipeNutrientResolutionItem extends Model
{
    public $timestamps = false;

    public const string MODE_RESOLVED_EXACT = 'RESOLVED_EXACT';

    public const string MODE_KEEP_UNRESOLVED = 'KEEP_UNRESOLVED';

    public const string STATUS_MISSING_RELATION = 'MISSING_RELATION';

    public function version(): BelongsTo
    {
        return $this->belongsTo(RecipeNutrientResolutionVersion::class, 'resolution_version_id');
    }

    public function food(): BelongsTo
    {
        return $this->belongsTo(Food::class);
    }

    public function nutrient(): BelongsTo
    {
        return $this->belongsTo(Nutrient::class);
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'recorded_on' => 'date:Y-m-d',
        ];
    }
}
