<?php

namespace App\Enums;

/**
 * Suite donnée au budget calorique à la clôture d'un bilan (FR-39).
 */
enum DecisionBilan: string
{
    case Accepter = 'accepter';
    case Modifier = 'modifier';
    case Conserver = 'conserver';

    public function libelle(): string
    {
        return match ($this) {
            self::Accepter => 'Ajustement accepté',
            self::Modifier => 'Budget modifié',
            self::Conserver => 'Budget conservé',
        };
    }
}
