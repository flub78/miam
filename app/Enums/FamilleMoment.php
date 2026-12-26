<?php

namespace App\Enums;

use Illuminate\Support\Str;

/**
 * Famille d'un moment de repas, qui lui donne sa couleur. Le moment est un texte
 * libre (FR-18) : la famille se déduit de ses mots, un moment inconnu va dans `Autre`.
 */
enum FamilleMoment: string
{
    case PetitDejeuner = 'teinte-4';
    case Dejeuner = 'teinte-3';
    case EnCas = 'teinte-2';
    case Diner = 'teinte-1';
    case Autre = 'neutre';

    public static function duMoment(string $moment): self
    {
        $moment = Str::lower(Str::ascii($moment));

        return match (true) {
            str_contains($moment, 'petit') => self::PetitDejeuner,
            preg_match('/gouter|collation|aper|dessert|en-cas|encas/', $moment) === 1 => self::EnCas,
            str_contains($moment, 'dejeuner') => self::Dejeuner,
            preg_match('/diner|souper/', $moment) === 1 => self::Diner,
            default => self::Autre,
        };
    }

    public function libelle(): string
    {
        return match ($this) {
            self::PetitDejeuner => 'Petit-déjeuner',
            self::Dejeuner => 'Déjeuner',
            self::EnCas => 'En-cas et desserts',
            self::Diner => 'Dîner',
            self::Autre => 'Autres',
        };
    }

    /**
     * Classe CSS qui porte la couleur (resources/css/filament/theme.css).
     */
    public function classe(): string
    {
        return 'miam-'.$this->value;
    }
}
