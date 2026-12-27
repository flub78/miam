<?php

namespace App\Enums;

use App\Enums\Concerns\EnBandes;

/**
 * Zones du rapport tour de taille / taille (FR-65), repères d'Ashwell repris de
 * `pdp`. Bornes basses incluses : un rapport de 0,5 est en risque accru.
 */
enum ZoneTourDeTaille: string
{
    use EnBandes;

    /**
     * Repère : garder le tour de taille sous la moitié de la taille.
     */
    public const REPERE = 0.5;

    case Sain = 'sain';
    case RisqueAccru = 'risque_accru';
    case RisqueEleve = 'risque_eleve';

    public function libelle(): string
    {
        return match ($this) {
            self::Sain => 'Sain (< 0,5)',
            self::RisqueAccru => 'Risque accru (0,5 à 0,6)',
            self::RisqueEleve => 'Risque élevé (≥ 0,6)',
        };
    }

    public function minimum(): ?float
    {
        return match ($this) {
            self::Sain => null,
            self::RisqueAccru => self::REPERE,
            self::RisqueEleve => 0.6,
        };
    }

    public function maximum(): ?float
    {
        return match ($this) {
            self::Sain => self::REPERE,
            self::RisqueAccru => 0.6,
            self::RisqueEleve => null,
        };
    }

    /**
     * Couleur de la bande (palette Okabe-Ito, comme les zones de corpulence).
     */
    public function couleur(): string
    {
        return match ($this) {
            self::Sain => '#009E73',
            self::RisqueAccru => '#E69F00',
            self::RisqueEleve => '#D55E00',
        };
    }
}
