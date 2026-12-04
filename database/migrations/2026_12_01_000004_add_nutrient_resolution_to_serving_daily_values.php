<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('serving_daily_value_calculations', function (Blueprint $table): void {
            $table->foreignId('nutrient_resolution_evaluation_id')
                ->nullable()
                ->constrained('nutrient_resolution_evaluations')
                ->restrictOnDelete();
            $table->integer('nutrient_resolution_version_number')->nullable();
            $table->text('nutrient_resolution_validation_status')->nullable();
            $table->boolean('nutrient_resolution_is_regulatory_eligible')->nullable();
        });

        DB::statement(<<<'SQL'
            ALTER TABLE serving_daily_value_regulatory_results
            DROP CONSTRAINT IF EXISTS serving_daily_value_regulatory_results_value_source_type_check
            SQL);

        DB::statement(<<<'SQL'
            ALTER TABLE serving_daily_value_regulatory_results
            ADD CONSTRAINT serving_daily_value_regulatory_results_value_source_type_check
            CHECK (value_source_type IN ('NUTRITION_CALCULATION', 'ADDED_SUGARS_FORMULATION', 'REGULATORY_NUTRIENT_RESOLUTION'))
            SQL);
    }

    public function down(): void
    {
        DB::statement(<<<'SQL'
            ALTER TABLE serving_daily_value_regulatory_results
            DROP CONSTRAINT IF EXISTS serving_daily_value_regulatory_results_value_source_type_check
            SQL);

        DB::statement(<<<'SQL'
            ALTER TABLE serving_daily_value_regulatory_results
            ADD CONSTRAINT serving_daily_value_regulatory_results_value_source_type_check
            CHECK (value_source_type IN ('NUTRITION_CALCULATION', 'ADDED_SUGARS_FORMULATION'))
            SQL);

        Schema::table('serving_daily_value_calculations', function (Blueprint $table): void {
            $table->dropForeign(['nutrient_resolution_evaluation_id']);
            $table->dropColumn([
                'nutrient_resolution_evaluation_id',
                'nutrient_resolution_version_number',
                'nutrient_resolution_validation_status',
                'nutrient_resolution_is_regulatory_eligible',
            ]);
        });
    }
};
