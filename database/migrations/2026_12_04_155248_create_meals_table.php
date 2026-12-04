<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Repas (FR-15 à FR-20) : estimation totale et métadonnées ; le détail par
     * aliment est dans `meal_items`.
     */
    public function up(): void
    {
        Schema::create('meals', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->dateTime('eaten_at');
            $table->string('moment', 40);
            $table->string('description', 1000)->nullable();
            $table->unsignedInteger('estimated_kcal');
            $table->string('context_tag', 60)->nullable();
            $table->string('note', 1000)->nullable();
            $table->string('photo_path')->nullable();
            $table->timestamps();
            $table->auditColumns();

            $table->index(['user_id', 'eaten_at']);
            $table->index(['user_id', 'context_tag']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('meals');
    }
};
