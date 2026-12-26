<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Bilans périodiques (FR-37 à FR-43), un par jour au plus. Les pentes sont
     * signées : négatives pour une perte.
     */
    public function up(): void
    {
        Schema::create('reviews', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->date('reviewed_on');
            $table->date('period_start');
            $table->decimal('observed_slope_kg_per_week', 4, 2)->nullable();
            $table->decimal('target_slope_kg_per_week', 4, 2);
            $table->unsignedSmallInteger('observed_maintenance_kcal')->nullable();
            $table->string('decision', 20);
            $table->text('conclusion');
            $table->date('next_review_on');
            $table->timestamps();
            $table->auditColumns();

            $table->unique(['user_id', 'reviewed_on']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('reviews');
    }
};
