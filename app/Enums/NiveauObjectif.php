<?php

namespace App\Enums;

/**
 * Position d'une moyenne par rapport à un objectif à deux niveaux (FR-67,
 * FR-68) : la valeur visée, souple, et la limite à respecter. Les seuils sont
 * toujours ceux de l'objectif de l'utilisateur.
 */
enum NiveauObjectif
{
    case Atteint;
    case Acceptable;
    case HorsLimite;

    /**
     * Calories : visées au plus, budget (plafond) à ne pas dépasser.
     */
    public static function calories(int $kcal, ?int $visees, int $budget): self
    {
        return match (true) {
            $kcal > $budget => self::HorsLimite,
            $visees !== null && $kcal > $visees => self::Acceptable,
            default => self::Atteint,
        };
    }

    /**
     * Protéines : cible à atteindre, minimum à respecter ; `null` si
     * l'utilisateur n'a fixé ni l'un ni l'autre.
     */
    public static function proteines(int $grammes, ?int $cible, ?int $minimum): ?self
    {
        return match (true) {
            $cible === null && $minimum === null => null,
            $minimum !== null && $grammes < $minimum => self::HorsLimite,
            $cible !== null && $grammes < $cible => self::Acceptable,
            default => self::Atteint,
        };
    }

    /**
     * Couleur Filament ; entre les deux niveaux, rien n'est reproché.
     */
    public function couleur(): string
    {
        return match ($this) {
            self::Atteint => 'success',
            self::Acceptable => 'gray',
            self::HorsLimite => 'warning',
        };
    }
}
