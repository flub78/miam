<?php

namespace App\Enums;

/**
 * Fichiers d'historique échangés au format `pdp` (FR-56, FR-63) : leur nom et
 * leurs colonnes, dans l'ordre d'écriture.
 */
enum TypeHistorique: string
{
    case Pesees = 'pesees';
    case Repas = 'repas';

    public function libelle(): string
    {
        return match ($this) {
            self::Pesees => 'Pesées',
            self::Repas => 'Repas',
        };
    }

    public function nomFichier(): string
    {
        return match ($this) {
            self::Pesees => 'weight.csv',
            self::Repas => 'food.csv',
        };
    }

    /**
     * @return list<string>
     */
    public function colonnes(): array
    {
        return match ($this) {
            self::Pesees => ['date', 'weight_kg', 'notes'],
            self::Repas => ['date', 'meal', 'description', 'calories_est', 'protein_g', 'notes'],
        };
    }

    /**
     * Colonnes sans lesquelles le fichier n'est pas importable.
     *
     * @return list<string>
     */
    public function colonnesObligatoires(): array
    {
        return match ($this) {
            self::Pesees => ['date', 'weight_kg'],
            self::Repas => ['date', 'meal', 'calories_est'],
        };
    }

    /**
     * Type reconnu d'après les en-têtes du fichier, `null` si aucun ne convient.
     *
     * @param  list<string>  $entetes
     */
    public static function depuisEntetes(array $entetes): ?self
    {
        foreach (self::cases() as $type) {
            if (array_diff($type->colonnesObligatoires(), $entetes) === []) {
                return $type;
            }
        }

        return null;
    }
}
