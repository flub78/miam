<?php

use App\Services\CompletionNutriments;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const COLONNES = ['carb_per_100', 'fat_per_100', 'fiber_per_100', 'carb_per_unit', 'fat_per_unit', 'fiber_per_unit'];

    /**
     * Glucides, lipides et fibres des aliments (FR-81), en grammes pour 100 g /
     * 100 ml et par pièce ou portion, `null` si inconnus. Les aliments déjà présents
     * sont complétés quand un aliment officiel leur correspond sûrement (FR-82).
     */
    public function up(): void
    {
        Schema::table('reference_foods', function (Blueprint $table) {
            foreach (self::COLONNES as $colonne) {
                $table->decimal($colonne, 5, 1)->nullable();
            }
        });

        CompletionNutriments::completer();
    }

    public function down(): void
    {
        Schema::table('reference_foods', function (Blueprint $table) {
            $table->dropColumn(self::COLONNES);
        });
    }
};
