<?php

namespace App\Services;

/**
 * Formatage des nombres affichés à l'utilisateur, à la française : milliers
 * séparés par une espace, virgule décimale.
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

    /**
     * « 84,3 » ; avec `$signe`, « +0,25 » pour une valeur positive (écart).
     */
    public static function decimal(float $valeur, int $decimales = 1, bool $signe = false): string
    {
        $texte = number_format($valeur, $decimales, ',', ' ');

        return $signe && round($valeur, $decimales) > 0 ? '+'.$texte : $texte;
    }
}
