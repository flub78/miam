<?php

namespace App\Enums;

/**
 * Mensurations suivies en plus du poids (FR-65, FR-66), avec leurs bornes de saisie.
 */
enum TypeMesure: string
{
    case TourDeTaille = 'tour_de_taille';
    case MasseGrasse = 'masse_grasse';

    public function libelle(): string
    {
        return match ($this) {
            self::TourDeTaille => 'Tour de taille',
            self::MasseGrasse => 'Masse grasse',
        };
    }

    public function unite(): string
    {
        return match ($this) {
            self::TourDeTaille => 'cm',
            self::MasseGrasse => '%',
        };
    }

    public function minimum(): int
    {
        return match ($this) {
            self::TourDeTaille => 40,
            self::MasseGrasse => 1,
        };
    }

    public function maximum(): int
    {
        return match ($this) {
            self::TourDeTaille => 250,
            self::MasseGrasse => 80,
        };
    }

    /**
     * @return array<string, string>
     */
    public static function options(): array
    {
        return collect(self::cases())->mapWithKeys(fn (self $type): array => [$type->value => $type->libelle()])->all();
    }
}
