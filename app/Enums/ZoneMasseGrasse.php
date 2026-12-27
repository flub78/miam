<?php

namespace App\Enums;

use Laraskel\Charts\Donnees\Bande;

/**
 * Zones de masse grasse (FR-66) d'un adulte, selon le sexe et l'âge (Gallagher
 * et al., AJCN 2000). Bornes basses incluses. La dernière tranche d'âge de
 * l'étude (60 à 79 ans) sert aussi au-delà.
 */
enum ZoneMasseGrasse: string
{
    /**
     * Âge à partir duquel les zones sont définies.
     */
    public const AGE_MINIMUM = 20;

    case Basse = 'basse';
    case Normale = 'normale';
    case Elevee = 'elevee';
    case Obesite = 'obesite';

    /**
     * Repère : limite haute de la zone normale, en %.
     */
    public static function repere(Sex $sexe, int $age): float
    {
        return self::seuils($sexe, $age)[1];
    }

    /**
     * Zones converties en bandes de fond du graphique.
     *
     * @return list<Bande>
     */
    public static function bandes(Sex $sexe, int $age): array
    {
        [$normale, $elevee, $obesite] = self::seuils($sexe, $age);

        return [
            new Bande("Basse (< {$normale} %)", null, $normale, self::Basse->couleur()),
            new Bande("Normale ({$normale} à {$elevee} %)", $normale, $elevee, self::Normale->couleur()),
            new Bande("Élevée ({$elevee} à {$obesite} %)", $elevee, $obesite, self::Elevee->couleur()),
            new Bande("Obésité (≥ {$obesite} %)", $obesite, null, self::Obesite->couleur()),
        ];
    }

    /**
     * Couleur de la bande (palette Okabe-Ito, comme les zones de corpulence).
     */
    public function couleur(): string
    {
        return match ($this) {
            self::Basse => '#56B4E9',
            self::Normale => '#009E73',
            self::Elevee => '#E69F00',
            self::Obesite => '#D55E00',
        };
    }

    /**
     * Bornes basses des zones normale, élevée et obésité, en %.
     *
     * @return array{float, float, float}
     */
    private static function seuils(Sex $sexe, int $age): array
    {
        return match ($sexe) {
            Sex::Femme => match (true) {
                $age < 40 => [21.0, 33.0, 39.0],
                $age < 60 => [23.0, 34.0, 40.0],
                default => [24.0, 36.0, 42.0],
            },
            Sex::Homme => match (true) {
                $age < 40 => [8.0, 20.0, 25.0],
                $age < 60 => [11.0, 22.0, 28.0],
                default => [13.0, 25.0, 30.0],
            },
        };
    }
}
