<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Plusieurs photos par repas (FR-16), celles que l'assistant a déjà estimées
     * et la photo dont vient chaque aliment (FR-19). La photo d'un repas existant
     * qui a des aliments est réputée estimée. L'origine des aliments déjà enregistrés est inconnue : elle reste
     * vide, retirer leur photo ne les retirera pas.
     */
    public function up(): void
    {
        Schema::table('meals', function (Blueprint $table) {
            $table->json('photo_paths')->nullable();
            $table->json('estimated_photo_paths')->nullable();
        });

        Schema::table('meal_items', function (Blueprint $table) {
            $table->string('photo_path')->nullable();
        });

        foreach (DB::table('meals')->whereNotNull('photo_path')->pluck('photo_path', 'id') as $id => $photo) {
            DB::table('meals')->where('id', $id)->update([
                'photo_paths' => json_encode([$photo]),
                'estimated_photo_paths' => DB::table('meal_items')->where('meal_id', $id)->exists() ? json_encode([$photo]) : null,
            ]);
        }

        Schema::table('meals', function (Blueprint $table) {
            $table->dropColumn('photo_path');
        });
    }

    /**
     * Seule la première photo de chaque repas est conservée.
     */
    public function down(): void
    {
        Schema::table('meals', function (Blueprint $table) {
            $table->string('photo_path')->nullable();
        });

        foreach (DB::table('meals')->whereNotNull('photo_paths')->pluck('photo_paths', 'id') as $id => $photos) {
            DB::table('meals')->where('id', $id)->update(['photo_path' => json_decode($photos, true)[0] ?? null]);
        }

        Schema::table('meal_items', function (Blueprint $table) {
            $table->dropColumn('photo_path');
        });

        Schema::table('meals', function (Blueprint $table) {
            $table->dropColumn(['photo_paths', 'estimated_photo_paths']);
        });
    }
};
