<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Table de référence calorique, propre à chaque utilisateur (FR-22 à FR-27) :
     * une valeur pour 100 g / 100 ml, une valeur par pièce ou portion, ou les deux.
     */
    public function up(): void
    {
        Schema::create('reference_foods', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('label', 150);
            $table->decimal('kcal_per_100', 6, 1)->nullable();
            $table->decimal('kcal_per_unit', 6, 1)->nullable();
            $table->string('unit_label', 60)->nullable();
            $table->timestamps();
            $table->auditColumns();

            $table->unique(['user_id', 'label']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('reference_foods');
    }
};
