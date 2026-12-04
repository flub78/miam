<?php

namespace App\Services;

use App\Models\Meal;

/**
 * Effets communs à la création et à la correction d'un repas, une fois ses
 * lignes enregistrées.
 */
final class MealRecorder
{
    /**
     * Le total du repas suit ses lignes quand il en a ; la table de référence
     * apprend des quantités précises (FR-23, FR-24).
     */
    public static function finaliser(Meal $repas): void
    {
        $lignes = $repas->items()->get();

        if ($lignes->isNotEmpty()) {
            $repas->update(['estimated_kcal' => (int) $lignes->sum('kcal')]);
        }

        ReferenceFoodLearning::apprendre($repas);
    }
}
