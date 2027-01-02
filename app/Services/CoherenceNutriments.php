<?php

namespace App\Services;

use App\Enums\Nutriment;

/**
 * Vraisemblance de nutriments estimés : ils ne peuvent ni apporter bien plus
 * d'énergie que les calories de l'aliment, ni peser plus que lui. Trop peu
 * d'énergie n'est pas une erreur : l'alcool, par exemple, n'est pas un nutriment suivi.
 */
final class CoherenceNutriments
{
    /**
     * Énergie admise au-delà des calories : en part, plus quelques kcal pour les
     * aliments très légers.
     */
    private const ENERGIE_ADMISE = 1.3;

    private const ENERGIE_ADMISE_KCAL = 15;

    /**
     * @param  array<value-of<Nutriment>, ?float>  $grammes  nutriments connus, pour la même quantité que les calories
     * @param  ?float  $kcal  `null` si inconnues : l'énergie n'est alors pas contrôlée
     * @param  bool  $pour100  valeurs pour 100 g / 100 ml, dont la somme est bornée
     */
    public static function vraisemblables(array $grammes, ?float $kcal, bool $pour100): bool
    {
        $energie = 0.0;

        foreach ($grammes as $nutriment => $valeur) {
            if ($valeur < 0) {
                return false;
            }

            $energie += (float) $valeur * Nutriment::from($nutriment)->kcalParGramme();
        }

        return ($kcal === null || $energie <= self::ENERGIE_ADMISE * $kcal + self::ENERGIE_ADMISE_KCAL)
            && (! $pour100 || array_sum($grammes) <= ReferenceFoodLearning::NUTRIMENTS_MAXIMUM_POUR_100);
    }
}
