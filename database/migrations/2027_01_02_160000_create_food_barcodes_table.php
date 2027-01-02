<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Codes-barres des aliments de la table de référence (FR-87) : plusieurs par aliment,
     * un seul aliment par code et par utilisateur.
     */
    public function up(): void
    {
        Schema::create('food_barcodes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('reference_food_id')->constrained()->cascadeOnDelete();
            $table->string('code', 14);
            $table->timestamps();
            $table->auditColumns();

            $table->unique(['user_id', 'code']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('food_barcodes');
    }
};
