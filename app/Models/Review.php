<?php

namespace App\Models;

use App\Enums\DecisionBilan;
use App\Models\Concerns\AppartientAUtilisateur;
use Database\Factories\ReviewFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Laraskel\Users\Models\Concerns\TracksAuthor;

/**
 * Bilan périodique clôturé (FR-37 à FR-43).
 *
 * @property int $id
 * @property int $user_id
 * @property Carbon $reviewed_on
 * @property Carbon $period_start
 * @property ?string $observed_slope_kg_per_week
 * @property string $target_slope_kg_per_week
 * @property ?int $observed_maintenance_kcal
 * @property DecisionBilan $decision
 * @property string $conclusion
 * @property Carbon $next_review_on
 */
class Review extends Model
{
    use AppartientAUtilisateur;

    /** @use HasFactory<ReviewFactory> */
    use HasFactory;

    use TracksAuthor;

    protected $fillable = [
        'reviewed_on', 'period_start', 'observed_slope_kg_per_week', 'target_slope_kg_per_week',
        'observed_maintenance_kcal', 'decision', 'conclusion', 'next_review_on',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'reviewed_on' => 'date',
            'period_start' => 'date',
            'observed_slope_kg_per_week' => 'decimal:2',
            'target_slope_kg_per_week' => 'decimal:2',
            'observed_maintenance_kcal' => 'integer',
            'decision' => DecisionBilan::class,
            'next_review_on' => 'date',
        ];
    }

    /**
     * Dernier bilan de l'utilisateur connecté.
     */
    public static function dernier(): ?self
    {
        return self::query()->latest('reviewed_on')->latest('id')->first();
    }
}
