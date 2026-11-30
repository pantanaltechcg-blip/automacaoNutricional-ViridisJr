<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'resolution_version_id',
    'decision_status',
    'normative_source',
    'normative_version',
    'evidence_type',
    'evidence_reference',
    'evidence_source',
    'evidence_version',
    'evidence_scope',
    'validated_by',
    'validated_on',
    'notes',
])]
class RecipeNutrientResolutionValidation extends Model
{
    public const UPDATED_AT = null;

    public const string STATUS_AUTHORIZED = 'AUTHORIZED';

    public const string STATUS_REJECTED = 'REJECTED';

    public const string STATUS_PENDING = 'PENDING';

    public function version(): BelongsTo
    {
        return $this->belongsTo(RecipeNutrientResolutionVersion::class, 'resolution_version_id');
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'validated_on' => 'date:Y-m-d',
        ];
    }
}
