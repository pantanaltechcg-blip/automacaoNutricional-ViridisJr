<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Models\LabelConfiguration;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpsertLabelConfigurationRequest extends FormRequest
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
            'product_name' => ['required', 'string', 'max:255'],
            'ingredients_list' => ['nullable', 'string', 'max:4000'],
            'allergens_notice' => ['nullable', 'string', 'max:1000'],
            'batch_code' => ['nullable', 'string', 'max:120'],
            'expiry_date' => ['nullable', 'string', 'max:120'],
            'net_weight_label' => ['nullable', 'string', 'max:120'],
            'manufacturer_contact' => ['nullable', 'string', 'max:500'],
            'servings_per_package_text' => ['nullable', 'string', 'max:120'],
            'layout_model' => ['required', 'string', Rule::in([
                LabelConfiguration::LAYOUT_VERTICAL,
                LabelConfiguration::LAYOUT_HORIZONTAL,
                LabelConfiguration::LAYOUT_LINEAR,
            ])],
            'font_size_pt' => ['required', 'integer', 'min:6', 'max:24'],
            'label_width_cm' => ['required', 'numeric', 'min:3', 'max:50'],
            'label_height_cm' => ['required', 'numeric', 'min:3', 'max:50'],
            'file_name' => ['nullable', 'string', 'max:160'],
        ];
    }
}
