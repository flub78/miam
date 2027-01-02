<?php

namespace App\Models;

use Database\Factories\MealItemFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Laraskel\Users\Models\Concerns\TracksAuthor;

/**
 * Ligne d'un repas : aliment, quantité, unité et calories. L'isolation par
 * utilisateur passe par le repas parent.
 *
 * @property int $id
 * @property int $meal_id
 * @property ?int $reference_food_id
 * @property string $label
 * @property ?string $quantity
 * @property ?string $unit
 * @property int $kcal
 * @property ?string $protein_g protéines en grammes, `null` si inconnues
 * @property ?string $carb_g glucides en grammes, `null` si inconnus (FR-83), de même pour les suivants
 * @property ?string $fat_g
 * @property ?string $fiber_g
 * @property ?string $photo_path photo du repas où l'assistant a reconnu l'aliment, `null` sinon
 */
class MealItem extends Model
{
    /** @use HasFactory<MealItemFactory> */
    use HasFactory;

    use TracksAuthor;

    /**
     * Unités d'une quantité mesurée en masse ou en volume : la valeur de
     * référence est alors exprimée pour 100 g / 100 ml.
     *
     * @var list<string>
     */
    public const UNITES_POUR_100 = ['g', 'ml'];

    /**
     * Cuillères à café et à soupe : volume en ml. Leur valeur de référence est
     * exprimée par cuillère ({@see ReferenceFood::valeur()}).
     *
     * @var array<string, int>
     */
    public const CUILLERES = ['cc' => 5, 'cs' => 15];

    /**
     * Unités proposées à la saisie.
     *
     * @var array<string, string>
     */
    public const UNITES = ['g' => 'g', 'ml' => 'ml', 'cc' => 'cc (c. à café)', 'cs' => 'cs (c. à soupe)', 'pièce' => 'pièce(s)', 'portion' => 'portion(s)'];

    protected $fillable = ['reference_food_id', 'label', 'quantity', 'unit', 'kcal', 'protein_g', 'carb_g', 'fat_g', 'fiber_g', 'photo_path'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'quantity' => 'decimal:1',
            'kcal' => 'integer',
            'protein_g' => 'decimal:1',
            'carb_g' => 'decimal:1',
            'fat_g' => 'decimal:1',
            'fiber_g' => 'decimal:1',
        ];
    }

    /**
     * @return BelongsTo<Meal, $this>
     */
    public function meal(): BelongsTo
    {
        return $this->belongsTo(Meal::class);
    }

    /**
     * @return BelongsTo<ReferenceFood, $this>
     */
    public function referenceFood(): BelongsTo
    {
        return $this->belongsTo(ReferenceFood::class);
    }

    /**
     * Vrai quand la quantité est précise (FR-23) : renseignée, positive et dans
     * une unité connue.
     */
    public function aUneQuantitePrecise(): bool
    {
        return $this->quantity !== null && (float) $this->quantity > 0 && array_key_exists((string) $this->unit, self::UNITES);
    }

    /**
     * Remplace « cuillère à soupe », « c. à café »… par « cs » et « cc ».
     */
    public static function abregerLesCuilleres(string $texte): string
    {
        return (string) preg_replace(['/c(?:uill[èe]res?|\.)?\s*à\s*s(?:oupe|\.)?/iu', '/c(?:uill[èe]res?|\.)?\s*à\s*c(?:afé|\.)?/iu'], ['cs', 'cc'], $texte);
    }

    /**
     * Calories d'une quantité à partir d'une valeur pour 100 g / 100 ml, ou par
     * cuillère, pièce ou portion, selon l'unité.
     */
    public static function calories(float $valeur, float $quantite, string $unite): int
    {
        return (int) round($valeur * $quantite / (in_array($unite, self::UNITES_POUR_100, true) ? 100 : 1));
    }

    /**
     * Valeur pour 100 g / 100 ml, ou par cuillère, pièce ou portion, d'où vient
     * la valeur (calories ou nutriment) d'une quantité non nulle.
     */
    public static function reference(float $valeur, float $quantite, string $unite): float
    {
        return $valeur * (in_array($unite, self::UNITES_POUR_100, true) ? 100 : 1) / $quantite;
    }

    /**
     * Valeur de référence exprimée dans une autre unité, en comptant 1 g par ml ;
     * `null` si l'une des deux est une pièce ou une portion, de masse inconnue.
     */
    public static function convertirReference(float $valeur, string $de, string $vers): ?float
    {
        // masse ou volume auquel se rapporte la référence de chaque unité
        $bases = [...array_fill_keys(self::UNITES_POUR_100, 100), ...self::CUILLERES];

        return isset($bases[$de], $bases[$vers]) ? $valeur * $bases[$vers] / $bases[$de] : null;
    }

    /**
     * Nutriment d'une quantité, en grammes au dixième, sur le même principe.
     */
    public static function grammes(float $valeur, float $quantite, string $unite): float
    {
        return round($valeur * $quantite / (in_array($unite, self::UNITES_POUR_100, true) ? 100 : 1), 1);
    }
}
