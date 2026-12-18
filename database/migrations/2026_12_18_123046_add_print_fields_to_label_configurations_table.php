<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('label_configurations', function (Blueprint $table): void {
            $table->text('sale_denomination')->nullable();
            $table->text('legal_name')->nullable();
            $table->text('taxpayer_document')->nullable();
            $table->text('business_address')->nullable();
            $table->text('conservation_instructions')->nullable();
            $table->boolean('transparent_nutrition_table')->default(false);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('label_configurations', function (Blueprint $table): void {
            $table->dropColumn([
                'sale_denomination',
                'legal_name',
                'taxpayer_document',
                'business_address',
                'conservation_instructions',
                'transparent_nutrition_table',
            ]);
        });
    }
};
