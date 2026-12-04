<?php

namespace App\Services;

/**
 * Formatage des nombres affichés à l'utilisateur, à la française : milliers
 * séparés par une espace, sans décimale.
 */
final class Nombre
{
    /**
     * « 1 234 » ; avec `$signe`, « +1 234 » pour une valeur positive (écart).
     */
    public static function entier(int|float $valeur, bool $signe = false): string
    {
        $texte = number_format($valeur, 0, ',', ' ');

        return $signe && round($valeur) > 0 ? '+'.$texte : $texte;
    }
}
