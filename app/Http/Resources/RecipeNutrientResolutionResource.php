<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Models\RecipeNutrientResolution;
use App\Models\RecipeNutrientResolutionItem;
use App\Models\RecipeNutrientResolutionValidation;
use App\Models\RecipeNutrientResolutionVersion;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin RecipeNutrientResolution */
class RecipeNutrientResolutionResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'id' => (int) $this->id,
            'recipe_id' => (int) $this->recipe_id,
            'current_version_number' => (int) $this->current_version_number,
            'versions' => $this->versions->map(static fn (RecipeNutrientResolutionVersion $v): array => [
                'id' => (int) $v->id,
                'version_number' => (int) $v->version_number,
                'normative_source' => $v->normative_source,
                'normative_version' => $v->normative_version,
                'registered_by' => $v->registered_by,
                'registered_on' => $v->registered_on->toDateString(),
                'change_reason' => $v->change_reason,
                'items' => $v->items->map(static fn (RecipeNutrientResolutionItem $item): array => [
                    'id' => (int) $item->id,
                    'position' => (int) $item->position,
                    'food_id' => (int) $item->food_id,
                    'nutrient_id' => (int) $item->nutrient_id,
                    'original_status' => $item->original_status,
                    'resolution_mode' => $item->resolution_mode,
                    'resolved_amount_per_100g' => $item->getRawOriginal('resolved_amount_per_100g') !== null
                        ? (string) $item->getRawOriginal('resolved_amount_per_100g')
                        : null,
                    'source_type' => $item->source_type,
                    'source_name' => $item->source_name,
                    'document_reference' => $item->document_reference,
                    'justification' => $item->justification,
                    'recorded_by' => $item->recorded_by,
                    'recorded_on' => $item->recorded_on->toDateString(),
                ])->values()->all(),
                'validations' => $v->validations->map(static fn (RecipeNutrientResolutionValidation $val): array => [
                    'id' => (int) $val->id,
                    'decision_status' => $val->decision_status,
                    'normative_source' => $val->normative_source,
                    'normative_version' => $val->normative_version,
                    'evidence_type' => $val->evidence_type,
                    'evidence_reference' => $val->evidence_reference,
                    'evidence_source' => $val->evidence_source,
                    'evidence_version' => $val->evidence_version,
                    'evidence_scope' => $val->evidence_scope,
                    'validated_by' => $val->validated_by,
                    'validated_on' => $val->validated_on->toDateString(),
                    'notes' => $val->notes,
                ])->values()->all(),
            ])->values()->all(),
        ];
    }
}
