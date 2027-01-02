<?php

namespace App\Services;

use App\Enums\Nutriment;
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
     * Empreintes des lignes d'un repas avant sa correction, pour n'apprendre
     * ensuite que des lignes ajoutées ou modifiées.
     *
     * @return array<int, array<string, string>> identifiant de ligne => empreinte des calories et de chaque nutriment, par colonne
     */
    public static function empreintes(Meal $repas): array
    {
        return $repas->items()->get()
            ->mapWithKeys(fn (MealItem $ligne): array => [$ligne->id => collect(['kcal', ...array_map(fn (Nutriment $nutriment): string => $nutriment->champ(), Nutriment::cases())])
                ->mapWithKeys(fn (string $champ): array => [$champ => self::empreinte($ligne, $champ)])
                ->all()])
            ->all();
    }

    /**
     * Le total du repas suit ses lignes quand il en a, celui des protéines
     * seulement si toutes les lignes ont les leurs ; la table de référence
     * apprend des quantités précises (FR-23, FR-24) des seules lignes ajoutées
     * ou modifiées depuis `$empreintesAvant`, pour qu'une même mesure ne compte
     * qu'une fois.
     *
     * @param  array<int, array<string, string>>  $empreintesAvant  {@see self::empreintes()} ; vide à la création
     * @return list<string> lignes non apprises car invraisemblables, à signaler
     */
    public static function finaliser(Meal $repas, array $empreintesAvant = []): array
    {
        $lignes = $repas->items()->get();

        if ($lignes->isNotEmpty()) {
            $repas->update([
                'estimated_kcal' => (int) $lignes->sum('kcal'),
                ...($lignes->contains(fn (MealItem $ligne): bool => $ligne->protein_g === null) ? [] : ['protein_g' => round((float) $lignes->sum('protein_g'), 1)]),
            ]);
        }

        $nouvelles = fn (string $champ): array => $lignes
            ->reject(fn (MealItem $ligne): bool => ($empreintesAvant[$ligne->id][$champ] ?? null) === self::empreinte($ligne, $champ))
            ->modelKeys();

        $nutriments = [];

        foreach (Nutriment::cases() as $nutriment) {
            $nutriments[$nutriment->value] = $nouvelles($nutriment->champ());
        }

        return ReferenceFoodLearning::apprendre($repas, $nouvelles('kcal'), $nutriments);
    }

    private static function empreinte(MealItem $ligne, string $champ): string
    {
        return implode('|', [ReferenceFood::normaliser($ligne->label), $ligne->quantity, $ligne->unit, $ligne->getAttribute($champ)]);
    }
}
