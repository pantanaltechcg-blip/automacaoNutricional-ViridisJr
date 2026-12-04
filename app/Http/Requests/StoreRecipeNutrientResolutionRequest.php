<?php

declare(strict_types=1);

namespace App\Http\Requests;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreRecipeNutrientResolutionRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'normative_source' => ['required', 'string', 'max:255'],
            'normative_version' => ['required', 'string', 'max:60'],
            'registered_by' => ['required', 'string', 'max:255'],
            'registered_on' => ['required', 'date_format:Y-m-d'],
            'change_reason' => ['nullable', 'string', 'max:500'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.position' => ['required', 'integer', 'min:1'],
            'items.*.food_id' => ['required', 'integer', 'exists:foods,id'],
            'items.*.nutrient_id' => ['required', 'integer', 'exists:nutrients,id'],
            'items.*.resolution_mode' => ['required', 'string', Rule::in(['RESOLVED_EXACT', 'KEEP_UNRESOLVED'])],
            'items.*.resolved_amount_per_100g' => ['nullable', 'string', 'regex:/^\d{1,5}(?:\.\d{1,2})?$/'],
            'items.*.source_type' => [
                'nullable',
                'string',
                Rule::in([
                    'MANUFACTURER_SPEC',
                    'LAB_REPORT',
                    'TECHNICAL_TABLE',
                    'NORMATIVE_REFERENCE',
                    'OPERATIONAL_FORM',
                ]),
            ],
            'items.*.source_name' => ['nullable', 'string', 'max:255'],
            'items.*.document_reference' => ['nullable', 'string', 'max:255'],
            'items.*.justification' => ['nullable', 'string', 'max:1000'],
            'items.*.recorded_by' => ['nullable', 'string', 'max:255'],
            'items.*.recorded_on' => ['nullable', 'date_format:Y-m-d'],
        ];
    }
}
