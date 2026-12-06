<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Repas d'un menu de la semaine (FR-52, FR-53) : jour (1 = lundi … 7 =
     * dimanche), moment, description et calories indicatives ; un repas libre
     * n'est pas quantifié.
     */
    public function up(): void
    {
        Schema::create('menu_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('weekly_menu_id')->constrained()->cascadeOnDelete();
            $table->unsignedTinyInteger('day');
            $table->string('moment', 40);
            $table->text('description');
            $table->unsignedSmallInteger('indicative_kcal')->nullable();
            $table->boolean('is_free_meal')->default(false);
            $table->timestamps();
            $table->auditColumns();

            $table->index(['weekly_menu_id', 'day']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('menu_items');
    }
};
