<?php

namespace App\Services;

use App\Models\Meal;
use App\Models\MealItem;
use App\Models\ReferenceFood;

/**
 * Effets communs à la création et à la correction d'un repas, une fois ses
 * lignes enregistrées.
 */
final class MealRecorder
{
    /**
     * Empreinte des lignes d'un repas avant sa correction, pour n'apprendre
     * ensuite que des lignes ajoutées ou modifiées.
     *
     * @return array<int, string> identifiant de ligne => empreinte
     */
    public static function empreintes(Meal $repas): array
    {
        return $repas->items()->get()
            ->mapWithKeys(fn (MealItem $ligne): array => [$ligne->id => self::empreinte($ligne)])
            ->all();
    }

    /**
     * Le total du repas suit ses lignes quand il en a ; la table de référence
     * apprend des quantités précises (FR-23, FR-24) des seules lignes ajoutées
     * ou modifiées depuis `$empreintesAvant`, pour qu'une même mesure ne compte
     * qu'une fois.
     *
     * @param  array<int, string>  $empreintesAvant  {@see self::empreintes()} ; vide à la création
     * @return list<string> lignes non apprises car invraisemblables, à signaler
     */
    public static function finaliser(Meal $repas, array $empreintesAvant = []): array
    {
        $lignes = $repas->items()->get();

        if ($lignes->isNotEmpty()) {
            $repas->update(['estimated_kcal' => (int) $lignes->sum('kcal')]);
        }

        $nouvelles = $lignes
            ->reject(fn (MealItem $ligne): bool => ($empreintesAvant[$ligne->id] ?? null) === self::empreinte($ligne))
            ->modelKeys();

        return ReferenceFoodLearning::apprendre($repas, $nouvelles);
    }

    private static function empreinte(MealItem $ligne): string
    {
        return implode('|', [ReferenceFood::normaliser($ligne->label), $ligne->quantity, $ligne->unit, $ligne->kcal]);
    }
}
