<?php

use App\Services\InitialReferenceFoods;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Protéines des aliments (FR-70), en grammes : dans la table de référence,
     * pour 100 g / 100 ml et par pièce ou portion, et sur les lignes d'un repas.
     * Les aliments de la table initiale déjà présents dans les comptes sont complétés.
     */
    public function up(): void
    {
        Schema::table('reference_foods', function (Blueprint $table) {
            $table->decimal('protein_per_100', 5, 1)->nullable()->after('kcal_per_100');
            $table->decimal('protein_per_unit', 5, 1)->nullable()->after('kcal_per_unit');
        });

        Schema::table('meal_items', function (Blueprint $table) {
            $table->decimal('protein_g', 6, 1)->nullable()->after('kcal');
        });

        InitialReferenceFoods::completerLesProteines();
    }

    public function down(): void
    {
        Schema::table('meal_items', function (Blueprint $table) {
            $table->dropColumn('protein_g');
        });

        Schema::table('reference_foods', function (Blueprint $table) {
            $table->dropColumn(['protein_per_100', 'protein_per_unit']);
        });
    }
};
