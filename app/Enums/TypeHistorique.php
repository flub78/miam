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
    case ToursDeTaille = 'tours_de_taille';
    case MassesGrasses = 'masses_grasses';

    public function libelle(): string
    {
        return match ($this) {
            self::Pesees => 'Pesées',
            self::Repas => 'Repas',
            self::ToursDeTaille => 'Tours de taille',
            self::MassesGrasses => 'Masses grasses',
        };
    }

    public function nomFichier(): string
    {
        return match ($this) {
            self::Pesees => 'weight.csv',
            self::Repas => 'food.csv',
            self::ToursDeTaille => 'waist.csv',
            self::MassesGrasses => 'bodyfat.csv',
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
            self::ToursDeTaille => ['date', 'waist_cm', 'notes'],
            self::MassesGrasses => ['date', 'bodyfat_pct', 'notes'],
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
            self::ToursDeTaille => ['date', 'waist_cm'],
            self::MassesGrasses => ['date', 'bodyfat_pct'],
        };
    }

    /**
     * Mensuration contenue dans le fichier, `null` pour les pesées et les repas.
     */
    public function mesure(): ?TypeMesure
    {
        return match ($this) {
            self::ToursDeTaille => TypeMesure::TourDeTaille,
            self::MassesGrasses => TypeMesure::MasseGrasse,
            self::Pesees, self::Repas => null,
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
