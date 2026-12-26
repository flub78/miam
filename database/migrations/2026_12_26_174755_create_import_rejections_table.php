<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Lignes rejetées d'un import (FR-57) : numéro dans le fichier, texte et motif.
     */
    public function up(): void
    {
        Schema::create('import_rejections', function (Blueprint $table) {
            $table->id();
            $table->foreignId('import_batch_id')->constrained()->cascadeOnDelete();
            $table->unsignedInteger('line_no');
            $table->text('raw');
            $table->string('reason', 500);
            $table->timestamps();
            $table->auditColumns();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('import_rejections');
    }
};
