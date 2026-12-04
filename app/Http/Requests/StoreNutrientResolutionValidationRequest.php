<?php

declare(strict_types=1);

namespace App\Http\Requests;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreNutrientResolutionValidationRequest extends FormRequest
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
            'decision_status' => ['required', 'string', Rule::in(['AUTHORIZED', 'REJECTED', 'PENDING'])],
            'normative_source' => ['required', 'string', 'max:255'],
            'normative_version' => ['required', 'string', 'max:60'],
            'evidence_type' => ['required', 'string', 'max:60'],
            'evidence_reference' => ['required', 'string', 'max:255'],
            'evidence_source' => ['required', 'string', 'max:255'],
            'evidence_version' => ['required', 'string', 'max:60'],
            'evidence_scope' => ['required', 'string', 'max:255'],
            'validated_by' => ['required', 'string', 'max:255'],
            'validated_on' => ['required', 'date_format:Y-m-d'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ];
    }
}
