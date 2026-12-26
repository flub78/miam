<?php

namespace App\Models;

use App\Models\Concerns\AppartientAUtilisateur;
use Database\Factories\TrackingSettingsFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Laraskel\Users\Models\Concerns\TracksAuthor;

/**
 * Réglages du suivi, un par utilisateur : intervalle entre deux bilans, date
 * du prochain bilan (FR-42) et dépense de maintenance adoptée lors d'un bilan
 * (FR-40).
 *
 * @property int $id
 * @property int $user_id
 * @property int $review_interval_days
 * @property ?Carbon $next_review_on
 * @property ?int $estimated_maintenance_kcal
 */
class TrackingSettings extends Model
{
    use AppartientAUtilisateur;

    /** @use HasFactory<TrackingSettingsFactory> */
    use HasFactory;

    use TracksAuthor;

    /**
     * Intervalle par défaut entre deux bilans, en jours.
     */
    public const INTERVALLE_PAR_DEFAUT = 21;

    protected $fillable = ['review_interval_days', 'next_review_on', 'estimated_maintenance_kcal'];

    /** @var array<string, mixed> */
    protected $attributes = ['review_interval_days' => self::INTERVALLE_PAR_DEFAUT];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'review_interval_days' => 'integer',
            'next_review_on' => 'date',
            'estimated_maintenance_kcal' => 'integer',
        ];
    }

    /**
     * Réglages de l'utilisateur connecté, avec les valeurs par défaut s'il n'en
     * a pas encore enregistré.
     */
    public static function courants(): self
    {
        return self::query()->firstOrNew();
    }
}
