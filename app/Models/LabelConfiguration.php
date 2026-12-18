<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'declared_nutrition_calculation_id',
    'product_name',
    'sale_denomination',
    'ingredients_list',
    'allergens_notice',
    'legal_name',
    'taxpayer_document',
    'business_address',
    'conservation_instructions',
    'transparent_nutrition_table',
    'batch_code',
    'expiry_date',
    'net_weight_label',
    'manufacturer_contact',
    'servings_per_package_text',
    'layout_model',
    'font_size_pt',
    'label_width_cm',
    'label_height_cm',
    'file_name',
])]
class LabelConfiguration extends Model
{
    public const LAYOUT_VERTICAL = 'VERTICAL';

    public const LAYOUT_HORIZONTAL = 'HORIZONTAL';

    public const LAYOUT_LINEAR = 'LINEAR';

    protected function casts(): array
    {
        return [
            'transparent_nutrition_table' => 'boolean',
        ];
    }

    public function declaredNutritionCalculation(): BelongsTo
    {
        return $this->belongsTo(DeclaredNutritionCalculation::class);
    }
}
