<?php

namespace App\Models;

use App\Models\Concerns\AppartientAUtilisateur;
use App\Services\CodeProduit;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Laraskel\Users\Models\Concerns\TracksAuthor;

/**
 * Code-barres d'un aliment de la table de l'utilisateur (FR-87), sous la forme donnée
 * par {@see CodeProduit::lire()}.
 *
 * @property int $id
 * @property int $user_id
 * @property int $reference_food_id
 * @property string $code
 * @property-read ReferenceFood $referenceFood
 */
class FoodBarcode extends Model
{
    use AppartientAUtilisateur;
    use TracksAuthor;

    protected $fillable = ['reference_food_id', 'code'];

    /**
     * @return BelongsTo<ReferenceFood, $this>
     */
    public function referenceFood(): BelongsTo
    {
        return $this->belongsTo(ReferenceFood::class);
    }

    /**
     * Aliment de l'utilisateur connecté qui porte ce code, `null` si aucun.
     */
    public static function aliment(string $code): ?ReferenceFood
    {
        return self::query()->with('referenceFood')->where('code', $code)->first()?->referenceFood;
    }
}
