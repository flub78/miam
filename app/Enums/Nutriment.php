<?php

namespace App\Enums;

use App\Services\Ciqual;

/**
 * Nutriments suivis en grammes, en plus des calories (FR-70, FR-81). La valeur de
 * chaque cas est le préfixe de ses colonnes : `fiber_per_100`, `fiber_per_unit`.
 */
enum Nutriment: string
{
    case Proteines = 'protein';
    case Glucides = 'carb';
    case Lipides = 'fat';
    case Fibres = 'fiber';

    /**
     * Ceux que l'on déduit des aliments, sans que l'utilisateur les note dans ses repas.
     *
     * @return list<self>
     */
    public static function deduits(): array
    {
        return [self::Glucides, self::Lipides, self::Fibres];
    }

    public function libelle(): string
    {
        return match ($this) {
            self::Proteines => 'Protéines',
            self::Glucides => 'Glucides',
            self::Lipides => 'Lipides',
            self::Fibres => 'Fibres',
        };
    }

    /**
     * Colonne d'une ligne de repas, en grammes pour sa quantité.
     */
    public function champ(): string
    {
        return $this->value.'_g';
    }

    /**
     * Champ de la valeur de référence demandée à l'assistant.
     */
    public function champAssistant(): string
    {
        return $this->cleOfficielle().'_reference';
    }

    public function pour100(): string
    {
        return $this->value.'_per_100';
    }

    public function parPortion(): string
    {
        return $this->value.'_per_unit';
    }

    /**
     * Clé de ce nutriment dans un aliment de {@see Ciqual}.
     *
     * @return 'proteines'|'glucides'|'lipides'|'fibres'
     */
    public function cleOfficielle(): string
    {
        return match ($this) {
            self::Proteines => 'proteines',
            self::Glucides => 'glucides',
            self::Lipides => 'lipides',
            self::Fibres => 'fibres',
        };
    }

    /**
     * Énergie d'un gramme, en kcal (règlement UE 1169/2011).
     */
    public function kcalParGramme(): int
    {
        return match ($this) {
            self::Proteines, self::Glucides => 4,
            self::Lipides => 9,
            self::Fibres => 2,
        };
    }
}
