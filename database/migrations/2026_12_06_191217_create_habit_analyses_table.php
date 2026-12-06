<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Analyse des habitudes, une par utilisateur (FR-49) : document vivant en
     * Markdown (freins, leviers, hypothèses à tester, stratégies).
     */
    public function up(): void
    {
        Schema::create('habit_analyses', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->unique()->constrained()->cascadeOnDelete();
            $table->longText('body');
            $table->timestamps();
            $table->auditColumns();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('habit_analyses');
    }
};
