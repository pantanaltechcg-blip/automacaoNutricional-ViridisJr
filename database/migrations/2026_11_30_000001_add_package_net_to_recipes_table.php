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
        Schema::table('recipes', function (Blueprint $table): void {
            $table->string('package_net_unit', 2)->nullable()->after('yield_unit');
        });

        DB::statement('ALTER TABLE recipes ADD COLUMN package_net_value NUMERIC NULL');
        DB::statement(<<<'SQL'
            ALTER TABLE recipes
            ADD CONSTRAINT recipes_package_net_value_positive_finite_check
            CHECK (
                package_net_value IS NULL
                OR (
                    package_net_value > 0
                    AND package_net_value <> 'Infinity'::numeric
                    AND package_net_value <> 'NaN'::numeric
                )
            )
            SQL);
        DB::statement(<<<'SQL'
            ALTER TABLE recipes
            ADD CONSTRAINT recipes_package_net_unit_check
            CHECK (package_net_unit IS NULL OR package_net_unit IN ('g', 'ml'))
            SQL);
        DB::statement(<<<'SQL'
            ALTER TABLE recipes
            ADD CONSTRAINT recipes_package_net_pair_check
            CHECK (
                (package_net_value IS NULL AND package_net_unit IS NULL)
                OR (package_net_value IS NOT NULL AND package_net_unit IS NOT NULL)
            )
            SQL);
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE recipes DROP CONSTRAINT IF EXISTS recipes_package_net_pair_check');
        DB::statement('ALTER TABLE recipes DROP CONSTRAINT IF EXISTS recipes_package_net_unit_check');
        DB::statement('ALTER TABLE recipes DROP CONSTRAINT IF EXISTS recipes_package_net_value_positive_finite_check');
        DB::statement('ALTER TABLE recipes DROP COLUMN IF EXISTS package_net_value');

        Schema::table('recipes', function (Blueprint $table): void {
            $table->dropColumn('package_net_unit');
        });
    }
};
