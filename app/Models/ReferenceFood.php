<?php

namespace App\Models;

use App\Models\Concerns\AppartientAUtilisateur;
use Database\Factories\ReferenceFoodFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Laraskel\Users\Models\Concerns\TracksAuthor;

/**
 * Entrée de la table de référence calorique de l'utilisateur (FR-22) : une
 * valeur pour 100 g / 100 ml, une valeur par pièce ou portion, ou les deux.
 * Le libellé est unique par utilisateur, à la casse et aux espaces près
 * (`normalized_label`, tenu à jour à l'enregistrement) : une nouvelle
 * estimation ajuste l'entrée existante au lieu de la dupliquer (FR-24).
 *
 * @property int $id
 * @property int $user_id
 * @property string $label
 * @property string $normalized_label
 * @property ?string $kcal_per_100
 * @property ?string $kcal_per_unit
 * @property ?string $unit_label
 */
class ReferenceFood extends Model
{
    use AppartientAUtilisateur;

    /** @use HasFactory<ReferenceFoodFactory> */
    use HasFactory;

    use TracksAuthor;

    protected $table = 'reference_foods';

    protected $fillable = ['label', 'kcal_per_100', 'kcal_per_unit', 'unit_label'];

    protected static function booted(): void
    {
        static::saving(function (ReferenceFood $entree): void {
            $entree->normalized_label = self::normaliser($entree->label);
        });
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'kcal_per_100' => 'decimal:1',
            'kcal_per_unit' => 'decimal:1',
        ];
    }

    /**
     * Forme normalisée d'un libellé, pour reconnaître un aliment quelle que soit
     * la casse ou les espaces saisis.
     */
    public static function normaliser(string $libelle): string
    {
        return mb_strtolower(trim((string) preg_replace('/\s+/u', ' ', $libelle)));
    }
}
