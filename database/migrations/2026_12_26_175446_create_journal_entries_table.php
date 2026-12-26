<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Journal de suivi (FR-47, FR-48) : chaque entrée fige le nombre de pesées et
     * de repas enregistrés sur les 7 jours finissant à sa date.
     */
    public function up(): void
    {
        Schema::create('journal_entries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('review_id')->nullable()->constrained()->nullOnDelete();
            $table->date('entered_on');
            $table->text('body');
            $table->unsignedSmallInteger('weigh_in_count_7d');
            $table->unsignedSmallInteger('meal_count_7d');
            $table->timestamps();
            $table->auditColumns();

            $table->index(['user_id', 'entered_on']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('journal_entries');
    }
};
