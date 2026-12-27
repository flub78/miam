<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Mensurations (FR-65, FR-66) : tour de taille en cm ou masse grasse en %,
     * selon `kind` ; indépendantes des pesées, plusieurs par jour permises.
     */
    public function up(): void
    {
        Schema::create('body_measurements', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('kind', 20);
            $table->date('measured_on');
            $table->decimal('value', 5, 1);
            $table->string('note', 500)->nullable();
            $table->timestamps();
            $table->auditColumns();

            $table->index(['user_id', 'kind', 'measured_on']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('body_measurements');
    }
};
