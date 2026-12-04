<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Models\NutrientResolutionEvaluation;
use App\Models\NutrientResolutionEvaluationCause;
use App\Models\NutrientResolutionEvaluationNutrient;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin NutrientResolutionEvaluation */
class NutrientResolutionEvaluationResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'id' => (int) $this->id,
            'nutrition_calculation_id' => (int) $this->nutrition_calculation_id,
            'resolution_version_id' => (int) $this->resolution_version_id,
            'recipe_id' => (int) $this->recipe_id,
            'resolution_version_number' => (int) $this->resolution_version_number,
            'validation_status' => $this->validation_status,
            'is_regulatory_eligible' => (bool) $this->is_regulatory_eligible,
            'rules_version' => $this->rules_version,
            'nutrients' => $this->nutrients->map(static fn (NutrientResolutionEvaluationNutrient $n): array => [
                'nutrient_id' => (int) $n->nutrient_id,
                'nutrient_name' => $n->nutrient_name,
                'nutrient_unit' => $n->nutrient_unit,
                'is_complete' => (bool) $n->is_complete,
                'is_regulatory_eligible' => (bool) $n->is_regulatory_eligible,
                'resolved_items_count' => (int) $n->resolved_items_count,
                'total' => $n->total_numerator !== null && $n->total_denominator !== null
                    ? ['numerator' => (string) $n->total_numerator, 'denominator' => (string) $n->total_denominator]
                    : null,
                'reference_100' => $n->reference_numerator !== null && $n->reference_denominator !== null
                    ? ['numerator' => (string) $n->reference_numerator, 'denominator' => (string) $n->reference_denominator]
                    : null,
            ])->values()->all(),
            'causes' => $this->causes->map(static fn (NutrientResolutionEvaluationCause $c): array => [
                'nutrient_id' => $c->nutrient_id !== null ? (int) $c->nutrient_id : null,
                'position' => $c->position !== null ? (int) $c->position : null,
                'cause_code' => $c->cause_code,
                'detail' => $c->detail,
            ])->values()->all(),
        ];
    }
}
