<?php

namespace App\Enums;

/**
 * Table d'où vient un aliment : celle de l'utilisateur ou la table officielle
 * Ciqual (FR-71). Lui donne sa couleur dans la liste des aliments (FR-79).
 */
enum OrigineAliment: string
{
    case Personnelle = 'teinte-1';
    case Officielle = 'teinte-3';

    public function libelle(): string
    {
        return match ($this) {
            self::Personnelle => 'Ma table',
            self::Officielle => 'Table officielle',
        };
    }

    /**
     * Classes CSS qui portent la couleur d'une ligne (resources/css/filament/theme.css).
     */
    public function classe(): string
    {
        return 'miam-ligne miam-'.$this->value;
    }
}
