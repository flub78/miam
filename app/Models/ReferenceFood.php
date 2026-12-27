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
 * @property ?string $protein_per_100 grammes, `null` si inconnues
 * @property ?string $kcal_per_unit
 * @property ?string $protein_per_unit grammes, `null` si inconnues
 * @property ?string $unit_label
 */
class ReferenceFood extends Model
{
    use AppartientAUtilisateur;

    /** @use HasFactory<ReferenceFoodFactory> */
    use HasFactory;

    use TracksAuthor;

    protected $table = 'reference_foods';

    protected $fillable = ['label', 'kcal_per_100', 'protein_per_100', 'kcal_per_unit', 'protein_per_unit', 'unit_label'];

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
            'protein_per_100' => 'decimal:1',
            'kcal_per_unit' => 'decimal:1',
            'protein_per_unit' => 'decimal:1',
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

    /**
     * Calories d'une quantité d'aliment déduites de la table de référence de
     * l'utilisateur connecté (FR-25), `null` si l'aliment est inconnu ou que la
     * quantité ne permet pas le calcul.
     */
    public static function caloriesPour(string $libelle, float $quantite, string $unite): ?int
    {
        $valeur = $quantite > 0 ? self::valeurPour($libelle, $unite) : null;

        return $valeur === null ? null : MealItem::calories($valeur, $quantite, $unite);
    }

    /**
     * Valeur connue de l'utilisateur connecté pour cette unité : kcal pour
     * 100 g / 100 ml, ou par pièce ou portion ; `null` si la table ne l'a pas.
     */
    public static function valeurPour(string $libelle, string $unite): ?float
    {
        return self::valeurConnue($libelle, in_array($unite, MealItem::UNITES_POUR_100, true) ? 'kcal_per_100' : 'kcal_per_unit');
    }

    /**
     * Protéines connues de l'utilisateur connecté pour cette unité (FR-70), en
     * grammes pour 100 g / 100 ml, ou par pièce ou portion ; `null` sinon.
     */
    public static function proteinesPour(string $libelle, string $unite): ?float
    {
        return self::valeurConnue($libelle, in_array($unite, MealItem::UNITES_POUR_100, true) ? 'protein_per_100' : 'protein_per_unit');
    }

    private static function valeurConnue(string $libelle, string $champ): ?float
    {
        $valeur = self::query()->where('normalized_label', self::normaliser($libelle))->value($champ);

        return $valeur === null ? null : (float) $valeur;
    }
}
