<?php

namespace App\Models;

use App\Enums\Nutriment;
use App\Models\Concerns\AppartientAUtilisateur;
use Database\Factories\ReferenceFoodFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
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
 * @property ?string $carb_per_100 glucides en grammes, `null` si inconnus (FR-81), de même pour les suivants
 * @property ?string $fat_per_100
 * @property ?string $fiber_per_100
 * @property ?string $carb_per_unit
 * @property ?string $fat_per_unit
 * @property ?string $fiber_per_unit
 */
class ReferenceFood extends Model
{
    use AppartientAUtilisateur;

    /** @use HasFactory<ReferenceFoodFactory> */
    use HasFactory;

    use TracksAuthor;

    protected $table = 'reference_foods';

    protected $fillable = ['label', 'kcal_per_100', 'protein_per_100', 'kcal_per_unit', 'protein_per_unit', 'unit_label', 'carb_per_100', 'fat_per_100', 'fiber_per_100', 'carb_per_unit', 'fat_per_unit', 'fiber_per_unit'];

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
            'carb_per_100' => 'decimal:1',
            'fat_per_100' => 'decimal:1',
            'fiber_per_100' => 'decimal:1',
            'carb_per_unit' => 'decimal:1',
            'fat_per_unit' => 'decimal:1',
            'fiber_per_unit' => 'decimal:1',
        ];
    }

    /**
     * Lignes de repas où cet aliment figure.
     *
     * @return HasMany<MealItem, $this>
     */
    public function mealItems(): HasMany
    {
        return $this->hasMany(MealItem::class);
    }

    /**
     * Codes-barres des produits du commerce qui sont cet aliment (FR-87).
     *
     * @return HasMany<FoodBarcode, $this>
     */
    public function barcodes(): HasMany
    {
        return $this->hasMany(FoodBarcode::class);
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
     * Entrée de l'utilisateur connecté portant ce libellé, à la casse et aux
     * espaces près ; `null` si l'aliment est inconnu.
     */
    public static function duLibelle(string $libelle): ?self
    {
        return self::query()->where('normalized_label', self::normaliser($libelle))->first();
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
     * 100 g / 100 ml, ou par cuillère, pièce ou portion ; `null` si la table ne l'a pas.
     */
    public static function valeurPour(string $libelle, string $unite): ?float
    {
        return self::valeurConnue($libelle, $unite, 'kcal');
    }

    /**
     * Nutriment connu de l'utilisateur connecté pour cette unité (FR-70, FR-81), en
     * grammes pour 100 g / 100 ml, ou par cuillère, pièce ou portion ; `null` sinon.
     */
    public static function nutrimentPour(Nutriment $nutriment, string $libelle, string $unite): ?float
    {
        return self::valeurConnue($libelle, $unite, $nutriment->value);
    }

    /**
     * @param  'kcal'|value-of<Nutriment>  $nature
     */
    private static function valeurConnue(string $libelle, string $unite, string $nature): ?float
    {
        return self::duLibelle($libelle)?->valeur($unite, $nature);
    }

    /**
     * Valeur de l'aliment pour 100 g / 100 ml, ou par cuillère, pièce ou portion,
     * selon l'unité ; `null` si inconnue. Une cuillère prend la valeur de la
     * portion si celle-ci est une cuillère (« 1 cs (~15g) »), sinon la valeur
     * pour 100 g / 100 ml d'après son volume, en comptant 1 g par ml.
     *
     * @param  'kcal'|value-of<Nutriment>  $nature
     */
    public function valeur(string $unite, string $nature): ?float
    {
        $pour100 = $this->getAttribute($nature.'_per_100');
        $parUnite = $this->getAttribute($nature.'_per_unit');
        $volume = MealItem::CUILLERES[$unite] ?? null;
        $cuillere = $this->cuillere();

        return match (true) {
            in_array($unite, MealItem::UNITES_POUR_100, true) => $pour100 === null ? null : (float) $pour100,
            $volume === null => $parUnite === null ? null : (float) $parUnite,
            $cuillere !== null && $parUnite !== null => (float) $parUnite * $volume / MealItem::CUILLERES[$cuillere],
            default => $pour100 === null ? null : (float) $pour100 * $volume / 100,
        };
    }

    /**
     * Cuillère que désigne la portion de référence (« 1 cc (~7g) », « 1 cuillère
     * à soupe »), `null` si c'est une autre portion.
     *
     * @return 'cc'|'cs'|null
     */
    public function cuillere(): ?string
    {
        return match (preg_match('/^\s*1\s*(cc|cs)(?!\p{L})/iu', MealItem::abregerLesCuilleres((string) $this->unit_label), $trouve) === 1 ? mb_strtolower($trouve[1]) : null) {
            'cc' => 'cc',
            'cs' => 'cs',
            default => null,
        };
    }
}
