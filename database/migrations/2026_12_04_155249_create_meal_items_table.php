<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Lignes d'un repas : aliment, quantité, unité, calories (FR-15, FR-16),
     * éventuellement rattachées à une entrée de la table de référence (FR-25).
     */
    public function up(): void
    {
        Schema::create('meal_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('meal_id')->constrained()->cascadeOnDelete();
            $table->foreignId('reference_food_id')->nullable()->constrained()->nullOnDelete();
            $table->string('label', 150);
            $table->decimal('quantity', 7, 1)->nullable();
            $table->string('unit', 30)->nullable();
            $table->unsignedInteger('kcal');
            $table->timestamps();
            $table->auditColumns();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('meal_items');
    }
};
