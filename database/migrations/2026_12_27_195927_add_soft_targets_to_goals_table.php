<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Objectifs à deux niveaux (FR-67, FR-68) : les calories visées, sous le
     * budget qui reste le plafond, et le minimum de protéines, sous la cible.
     */
    public function up(): void
    {
        Schema::table('goals', function (Blueprint $table) {
            $table->unsignedSmallInteger('calorie_target_kcal')->nullable()->after('daily_calorie_budget');
            $table->unsignedSmallInteger('protein_minimum_g')->nullable()->after('protein_target_g');
        });
    }

    public function down(): void
    {
        Schema::table('goals', function (Blueprint $table) {
            $table->dropColumn(['calorie_target_kcal', 'protein_minimum_g']);
        });
    }
};
