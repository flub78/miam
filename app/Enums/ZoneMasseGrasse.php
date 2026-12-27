<?php

namespace App\Enums;

use App\Enums\Concerns\EnBandes;

/**
 * Zones de masse grasse (FR-66) d'un homme adulte, reprises de `pdp` (Gallagher
 * et al., AJCN 2000 ; ACE). Bornes basses incluses. Elles ne valent pas pour une
 * femme, dont la masse grasse normale est plus élevée.
 */
enum ZoneMasseGrasse: string
{
    use EnBandes;

    /**
     * Repère : limite haute de la zone normale, en %.
     */
    public const REPERE = 20.0;

    case Athletique = 'athletique';
    case Normale = 'normale';
    case Limite = 'limite';
    case Elevee = 'elevee';
    case Obesite = 'obesite';

    public function libelle(): string
    {
        return match ($this) {
            self::Athletique => 'Athlétique (< 10 %)',
            self::Normale => 'Normale (10 à 20 %)',
            self::Limite => 'Limite (20 à 25 %)',
            self::Elevee => 'Élevée (25 à 30 %)',
            self::Obesite => 'Obésité (≥ 30 %)',
        };
    }

    public function minimum(): ?float
    {
        return match ($this) {
            self::Athletique => null,
            self::Normale => 10.0,
            self::Limite => self::REPERE,
            self::Elevee => 25.0,
            self::Obesite => 30.0,
        };
    }

    public function maximum(): ?float
    {
        return match ($this) {
            self::Athletique => 10.0,
            self::Normale => self::REPERE,
            self::Limite => 25.0,
            self::Elevee => 30.0,
            self::Obesite => null,
        };
    }

    /**
     * Couleur de la bande (palette Okabe-Ito, comme les zones de corpulence).
     */
    public function couleur(): string
    {
        return match ($this) {
            self::Athletique => '#56B4E9',
            self::Normale => '#009E73',
            self::Limite => '#F0E442',
            self::Elevee => '#E69F00',
            self::Obesite => '#D55E00',
        };
    }
}
