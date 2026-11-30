<?php

declare(strict_types=1);

namespace App\Http\Requests;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StorePortionAuthorizationRequest extends FormRequest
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
            'regulatory_profile_id' => ['required', 'integer', 'exists:regulatory_profiles,id'],
            'portion_value' => ['required', 'string', 'regex:/^(?=.*[1-9])\d+(?:\.\d+)?$/'],
            'portion_unit' => ['required', 'string', Rule::in(['g', 'ml'])],
            'household_measure_mode' => ['required', 'string', Rule::in(['PROVIDED', 'WAIVED', 'NOT_APPLICABLE'])],
            'household_measure' => [
                Rule::requiredIf(fn (): bool => $this->input('household_measure_mode') === 'PROVIDED'),
                'nullable',
                'string',
                'max:255',
            ],
            'justification' => [
                Rule::requiredIf(fn (): bool => in_array($this->input('household_measure_mode'), ['WAIVED', 'NOT_APPLICABLE'], true)),
                'nullable',
                'string',
                'max:500',
            ],
            'reference_code' => ['required', 'string', 'max:120'],
            'reference_version' => ['required', 'string', 'max:60'],
            'reference_source' => ['required', 'string', 'max:255'],
            'validated_by' => ['required', 'string', 'max:255'],
            'validated_on' => ['nullable', 'date_format:Y-m-d'],
            'energy_applicabilities' => ['nullable', 'array'],
            'energy_applicabilities.*.status' => ['required', 'string', Rule::in(['APPLICABLE', 'NOT_APPLICABLE'])],
            'energy_applicabilities.*.justification' => ['nullable', 'string', 'max:500'],
        ];
    }
}
