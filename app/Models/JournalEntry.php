<?php

namespace App\Models;

use App\Models\Concerns\AppartientAUtilisateur;
use App\Services\LoggingRegularity;
use Database\Factories\JournalEntryFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Laraskel\Users\Models\Concerns\TracksAuthor;

/**
 * Entrée du journal de suivi (FR-47), saisie ou issue d'un bilan (FR-41).
 *
 * La régularité de saisie (FR-48) est comptée à la création, sur les 7 jours
 * finissant à la date de l'entrée, puis figée ; changer la date la recompte.
 *
 * @property int $id
 * @property int $user_id
 * @property ?int $review_id
 * @property Carbon $entered_on
 * @property string $body
 * @property int $weigh_in_count_7d
 * @property int $meal_count_7d
 */
class JournalEntry extends Model
{
    use AppartientAUtilisateur;

    /** @use HasFactory<JournalEntryFactory> */
    use HasFactory;

    use TracksAuthor;

    protected $fillable = ['review_id', 'entered_on', 'body'];

    protected static function booted(): void
    {
        static::creating(fn (JournalEntry $entree) => self::figerLaRegularite($entree));

        static::updating(function (JournalEntry $entree): void {
            if ($entree->isDirty('entered_on')) {
                self::figerLaRegularite($entree);
            }
        });
    }

    private static function figerLaRegularite(JournalEntry $entree): void
    {
        $comptes = LoggingRegularity::deUtilisateur($entree->user_id)->comptes($entree->entered_on);

        $entree->weigh_in_count_7d = $comptes['pesees'];
        $entree->meal_count_7d = $comptes['repas'];
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'entered_on' => 'date',
            'weigh_in_count_7d' => 'integer',
            'meal_count_7d' => 'integer',
        ];
    }

    /**
     * « 5 pesées, 20 repas ».
     */
    public function regularite(): string
    {
        return $this->weigh_in_count_7d.' '.($this->weigh_in_count_7d > 1 ? 'pesées' : 'pesée').', '.$this->meal_count_7d.' repas';
    }
}
