<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('recipe_nutrient_resolutions', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('recipe_id')->unique()->constrained('recipes')->restrictOnDelete();
            $table->unsignedInteger('current_version_number')->default(1);
            $table->timestamps();
        });

        DB::statement(<<<'SQL'
            ALTER TABLE recipe_nutrient_resolutions
            ADD CONSTRAINT recipe_nutrient_resolutions_version_positive_check
            CHECK (current_version_number >= 1)
            SQL);

        Schema::create('recipe_nutrient_resolution_versions', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('resolution_id')->constrained('recipe_nutrient_resolutions')->restrictOnDelete();
            $table->foreignId('recipe_id')->constrained('recipes')->restrictOnDelete();
            $table->unsignedInteger('version_number');
            $table->text('normative_source');
            $table->text('normative_version');
            $table->text('registered_by');
            $table->date('registered_on');
            $table->text('change_reason')->nullable();
            $table->timestamp('created_at')->useCurrent();

            $table->unique(['resolution_id', 'version_number'], 'recipe_nutrient_res_versions_unique');
        });

        DB::statement(<<<'SQL'
            ALTER TABLE recipe_nutrient_resolution_versions
            ADD CONSTRAINT recipe_nutrient_resolution_versions_number_positive_check
            CHECK (version_number >= 1)
            SQL);

        Schema::create('recipe_nutrient_resolution_items', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('resolution_version_id')
                ->constrained('recipe_nutrient_resolution_versions')
                ->restrictOnDelete();
            $table->unsignedInteger('position');
            $table->foreignId('food_id')->constrained('foods')->restrictOnDelete();
            $table->foreignId('nutrient_id')->constrained('nutrients')->restrictOnDelete();
            $table->text('original_status');
            $table->text('resolution_mode');
            $table->decimal('resolved_amount_per_100g', 7, 2)->nullable();
            $table->text('source_type')->nullable();
            $table->text('source_name')->nullable();
            $table->text('document_reference')->nullable();
            $table->text('justification')->nullable();
            $table->text('recorded_by');
            $table->date('recorded_on');

            $table->unique(
                ['resolution_version_id', 'position', 'nutrient_id'],
                'recipe_nutrient_res_items_version_pos_nutrient_unique',
            );
            $table->index(['food_id', 'nutrient_id'], 'recipe_nutrient_res_items_food_nutrient_idx');
        });

        DB::statement(<<<'SQL'
            ALTER TABLE recipe_nutrient_resolution_items
            ADD CONSTRAINT recipe_nutrient_resolution_items_position_positive_check
            CHECK (position >= 1)
            SQL);

        DB::statement(<<<'SQL'
            ALTER TABLE recipe_nutrient_resolution_items
            ADD CONSTRAINT recipe_nutrient_resolution_items_original_status_check
            CHECK (original_status IN ('MISSING_RELATION', 'TRACE', 'NA', 'ABSENT', 'REEVALUATION'))
            SQL);

        DB::statement(<<<'SQL'
            ALTER TABLE recipe_nutrient_resolution_items
            ADD CONSTRAINT recipe_nutrient_resolution_items_mode_check
            CHECK (resolution_mode IN ('RESOLVED_EXACT', 'KEEP_UNRESOLVED'))
            SQL);

        DB::statement(<<<'SQL'
            ALTER TABLE recipe_nutrient_resolution_items
            ADD CONSTRAINT recipe_nutrient_resolution_items_source_type_check
            CHECK (
                source_type IS NULL
                OR source_type IN (
                    'MANUFACTURER_SPEC',
                    'LAB_REPORT',
                    'TECHNICAL_TABLE',
                    'NORMATIVE_REFERENCE',
                    'OPERATIONAL_FORM'
                )
            )
            SQL);

        DB::statement(<<<'SQL'
            ALTER TABLE recipe_nutrient_resolution_items
            ADD CONSTRAINT recipe_nutrient_resolution_items_shape_check
            CHECK (
                (
                    resolution_mode = 'RESOLVED_EXACT'
                    AND resolved_amount_per_100g IS NOT NULL
                    AND resolved_amount_per_100g >= 0
                    AND source_type IS NOT NULL
                    AND source_name IS NOT NULL
                    AND document_reference IS NOT NULL
                )
                OR (
                    resolution_mode = 'KEEP_UNRESOLVED'
                    AND resolved_amount_per_100g IS NULL
                )
            )
            SQL);

        Schema::create('recipe_nutrient_resolution_validations', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('resolution_version_id')
                ->constrained('recipe_nutrient_resolution_versions')
                ->restrictOnDelete();
            $table->text('decision_status');
            $table->text('normative_source');
            $table->text('normative_version');
            $table->text('evidence_type');
            $table->text('evidence_reference');
            $table->text('evidence_source');
            $table->text('evidence_version');
            $table->text('evidence_scope');
            $table->text('validated_by');
            $table->date('validated_on');
            $table->text('notes')->nullable();
            $table->timestamp('created_at')->useCurrent();
        });

        DB::statement(<<<'SQL'
            ALTER TABLE recipe_nutrient_resolution_validations
            ADD CONSTRAINT recipe_nutrient_resolution_validations_decision_check
            CHECK (decision_status IN ('AUTHORIZED', 'REJECTED', 'PENDING'))
            SQL);
    }

    public function down(): void
    {
        Schema::dropIfExists('recipe_nutrient_resolution_validations');
        Schema::dropIfExists('recipe_nutrient_resolution_items');
        Schema::dropIfExists('recipe_nutrient_resolution_versions');
        Schema::dropIfExists('recipe_nutrient_resolutions');
    }
};
