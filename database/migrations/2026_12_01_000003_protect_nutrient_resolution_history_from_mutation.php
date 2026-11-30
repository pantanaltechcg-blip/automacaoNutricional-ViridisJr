<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /** @var list<string> */
    private const IMMUTABLE_TABLES = [
        'recipe_nutrient_resolution_versions',
        'recipe_nutrient_resolution_items',
        'recipe_nutrient_resolution_validations',
        'nutrient_resolution_evaluations',
        'nutrient_resolution_evaluation_nutrients',
        'nutrient_resolution_evaluation_items',
        'nutrient_resolution_evaluation_causes',
    ];

    public function up(): void
    {
        DB::statement(<<<'SQL'
            CREATE OR REPLACE FUNCTION prevent_nutrient_resolution_history_mutation()
            RETURNS TRIGGER AS $$
            BEGIN
                RAISE EXCEPTION 'Regulatory nutrient resolution and evaluation history is immutable.';
            END;
            $$ LANGUAGE plpgsql
            SQL);

        foreach (self::IMMUTABLE_TABLES as $table) {
            DB::statement(<<<SQL
                CREATE TRIGGER {$table}_prevent_mutation
                BEFORE UPDATE OR DELETE ON {$table}
                FOR EACH ROW
                EXECUTE FUNCTION prevent_nutrient_resolution_history_mutation()
                SQL);
        }
    }

    public function down(): void
    {
        foreach (array_reverse(self::IMMUTABLE_TABLES) as $table) {
            DB::statement("DROP TRIGGER IF EXISTS {$table}_prevent_mutation ON {$table}");
        }

        DB::statement('DROP FUNCTION IF EXISTS prevent_nutrient_resolution_history_mutation()');
    }
};
