<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const COLONNES = ['carb_g', 'fat_g', 'fiber_g'];

    /**
     * Glucides, lipides et fibres de chaque aliment d'un repas (FR-83), en grammes,
     * `null` si inconnus. Les repas déjà enregistrés ne sont pas modifiés.
     */
    public function up(): void
    {
        Schema::table('meal_items', function (Blueprint $table) {
            foreach (self::COLONNES as $colonne) {
                $table->decimal($colonne, 6, 1)->nullable();
            }
        });
    }

    public function down(): void
    {
        Schema::table('meal_items', function (Blueprint $table) {
            $table->dropColumn(self::COLONNES);
        });
    }
};
