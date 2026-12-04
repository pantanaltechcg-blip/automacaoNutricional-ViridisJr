<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('label_configurations', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('declared_nutrition_calculation_id')
                ->unique()
                ->constrained('declared_nutrition_calculations')
                ->cascadeOnDelete();
            $table->text('product_name');
            $table->text('ingredients_list')->nullable();
            $table->text('allergens_notice')->nullable();
            $table->text('batch_code')->nullable();
            $table->text('expiry_date')->nullable();
            $table->text('net_weight_label')->nullable();
            $table->text('manufacturer_contact')->nullable();
            $table->text('servings_per_package_text')->nullable();
            $table->string('layout_model', 20)->default('VERTICAL');
            $table->unsignedSmallInteger('font_size_pt')->default(10);
            $table->decimal('label_width_cm', 6, 2)->default(10.00);
            $table->decimal('label_height_cm', 6, 2)->default(15.00);
            $table->text('file_name')->nullable();
            $table->timestamps();
        });

        DB::statement("ALTER TABLE label_configurations ADD CONSTRAINT label_configurations_layout_model_check CHECK (layout_model IN ('VERTICAL', 'HORIZONTAL', 'LINEAR'))");
        DB::statement('ALTER TABLE label_configurations ADD CONSTRAINT label_configurations_dimensions_check CHECK (font_size_pt >= 6 AND font_size_pt <= 24 AND label_width_cm >= 3 AND label_width_cm <= 50 AND label_height_cm >= 3 AND label_height_cm <= 50)');
    }

    public function down(): void
    {
        Schema::dropIfExists('label_configurations');
    }
};
