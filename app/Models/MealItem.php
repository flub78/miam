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
     * Unités proposées à la saisie.
     *
     * @var array<string, string>
     */
    public const UNITES = ['g' => 'g', 'ml' => 'ml', 'pièce' => 'pièce(s)', 'portion' => 'portion(s)'];

    protected $fillable = ['reference_food_id', 'label', 'quantity', 'unit', 'kcal', 'protein_g'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'quantity' => 'decimal:1',
            'kcal' => 'integer',
            'protein_g' => 'decimal:1',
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
     * Calories d'une quantité à partir d'une valeur pour 100 g / 100 ml, ou par
     * pièce ou portion, selon l'unité.
     */
    public static function calories(float $valeur, float $quantite, string $unite): int
    {
        return (int) round($valeur * $quantite / (in_array($unite, self::UNITES_POUR_100, true) ? 100 : 1));
    }

    /**
     * Protéines d'une quantité, en grammes au dixième, sur le même principe.
     */
    public static function proteines(float $valeur, float $quantite, string $unite): float
    {
        return round($valeur * $quantite / (in_array($unite, self::UNITES_POUR_100, true) ? 100 : 1), 1);
    }
}
