<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('nutrient_resolution_evaluations', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('nutrition_calculation_id')
                ->constrained('nutrition_calculations')
                ->restrictOnDelete();
            $table->foreignId('resolution_version_id')
                ->constrained('recipe_nutrient_resolution_versions')
                ->restrictOnDelete();
            $table->foreignId('validation_id')
                ->nullable()
                ->constrained('recipe_nutrient_resolution_validations')
                ->restrictOnDelete();
            $table->foreignId('recipe_id')->constrained('recipes')->restrictOnDelete();
            $table->unsignedInteger('resolution_version_number');
            $table->text('validation_status')->nullable();
            $table->boolean('is_regulatory_eligible');
            $table->text('rules_version');
            $table->timestamp('created_at')->useCurrent();
        });

        Schema::create('nutrient_resolution_evaluation_nutrients', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('evaluation_id')
                ->constrained('nutrient_resolution_evaluations')
                ->restrictOnDelete();
            $table->foreignId('nutrient_id')->constrained('nutrients')->restrictOnDelete();
            $table->text('nutrient_name');
            $table->text('nutrient_unit');
            $table->boolean('is_complete');
            $table->boolean('is_regulatory_eligible');
            $table->unsignedInteger('resolved_items_count')->default(0);

            $table->unique(['evaluation_id', 'nutrient_id'], 'nutrient_res_eval_nutrients_unique');
        });

        DB::statement(<<<'SQL'
            ALTER TABLE nutrient_resolution_evaluation_nutrients
                ADD COLUMN total_numerator NUMERIC,
                ADD COLUMN total_denominator NUMERIC,
                ADD COLUMN reference_numerator NUMERIC,
                ADD COLUMN reference_denominator NUMERIC
            SQL);

        DB::statement(<<<'SQL'
            ALTER TABLE nutrient_resolution_evaluation_nutrients
            ADD CONSTRAINT nutrient_res_eval_nutrients_total_ratio_check
            CHECK (
                (total_numerator IS NULL AND total_denominator IS NULL)
                OR (
                    total_numerator IS NOT NULL
                    AND total_denominator IS NOT NULL
                    AND total_numerator NOT IN ('Infinity'::numeric, '-Infinity'::numeric, 'NaN'::numeric)
                    AND total_denominator NOT IN ('Infinity'::numeric, 'NaN'::numeric)
                    AND scale(total_numerator) = 0
                    AND scale(total_denominator) = 0
                    AND total_denominator > 0
                    AND (total_numerator <> 0 OR total_denominator = 1)
                )
            )
            SQL);

        DB::statement(<<<'SQL'
            ALTER TABLE nutrient_resolution_evaluation_nutrients
            ADD CONSTRAINT nutrient_res_eval_nutrients_reference_ratio_check
            CHECK (
                (reference_numerator IS NULL AND reference_denominator IS NULL)
                OR (
                    reference_numerator IS NOT NULL
                    AND reference_denominator IS NOT NULL
                    AND reference_numerator NOT IN ('Infinity'::numeric, '-Infinity'::numeric, 'NaN'::numeric)
                    AND reference_denominator NOT IN ('Infinity'::numeric, 'NaN'::numeric)
                    AND scale(reference_numerator) = 0
                    AND scale(reference_denominator) = 0
                    AND reference_denominator > 0
                    AND (reference_numerator <> 0 OR reference_denominator = 1)
                )
            )
            SQL);

        Schema::create('nutrient_resolution_evaluation_items', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('evaluation_id')
                ->constrained('nutrient_resolution_evaluations')
                ->restrictOnDelete();
            $table->foreignId('nutrient_id')->constrained('nutrients')->restrictOnDelete();
            $table->unsignedInteger('position');
            $table->foreignId('food_id')->constrained('foods')->restrictOnDelete();
            $table->text('original_status');
            $table->text('resolution_mode');
            $table->decimal('source_amount_per_100g', 7, 2)->nullable();
            $table->text('source_type')->nullable();
            $table->text('source_name')->nullable();
            $table->text('document_reference')->nullable();
            $table->text('justification')->nullable();
        });

        DB::statement(<<<'SQL'
            ALTER TABLE nutrient_resolution_evaluation_items
                ADD COLUMN contribution_numerator NUMERIC,
                ADD COLUMN contribution_denominator NUMERIC
            SQL);

        DB::statement(<<<'SQL'
            ALTER TABLE nutrient_resolution_evaluation_items
            ADD CONSTRAINT nutrient_res_eval_items_ratio_check
            CHECK (
                (contribution_numerator IS NULL AND contribution_denominator IS NULL)
                OR (
                    contribution_numerator IS NOT NULL
                    AND contribution_denominator IS NOT NULL
                    AND contribution_numerator NOT IN ('Infinity'::numeric, '-Infinity'::numeric, 'NaN'::numeric)
                    AND contribution_denominator NOT IN ('Infinity'::numeric, 'NaN'::numeric)
                    AND scale(contribution_numerator) = 0
                    AND scale(contribution_denominator) = 0
                    AND contribution_denominator > 0
                    AND (contribution_numerator <> 0 OR contribution_denominator = 1)
                )
            )
            SQL);

        Schema::create('nutrient_resolution_evaluation_causes', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('evaluation_id')
                ->constrained('nutrient_resolution_evaluations')
                ->restrictOnDelete();
            $table->unsignedBigInteger('nutrient_id')->nullable();
            $table->unsignedInteger('position')->nullable();
            $table->text('cause_code');
            $table->text('detail')->nullable();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('nutrient_resolution_evaluation_causes');
        Schema::dropIfExists('nutrient_resolution_evaluation_items');
        Schema::dropIfExists('nutrient_resolution_evaluation_nutrients');
        Schema::dropIfExists('nutrient_resolution_evaluations');
    }
};
