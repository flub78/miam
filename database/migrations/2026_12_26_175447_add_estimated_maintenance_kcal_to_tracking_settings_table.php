<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Dépense de maintenance observée, adoptée par l'utilisateur lors d'un bilan
     * (FR-40) ; `null` : estimation théorique du profil.
     */
    public function up(): void
    {
        Schema::table('tracking_settings', function (Blueprint $table) {
            $table->unsignedSmallInteger('estimated_maintenance_kcal')->nullable()->after('next_review_on');
        });
    }

    public function down(): void
    {
        Schema::table('tracking_settings', function (Blueprint $table) {
            $table->dropColumn('estimated_maintenance_kcal');
        });
    }
};
