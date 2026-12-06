<?php

namespace App\Models;

use App\Models\Concerns\AppartientAUtilisateur;
use Database\Factories\WeeklyMenuFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;
use Laraskel\Users\Models\Concerns\TracksAuthor;

/**
 * Menu indicatif d'une semaine (FR-52) : un plan, distinct du journal réel ;
 * un par utilisateur et par semaine, repéré par son lundi.
 *
 * @property int $id
 * @property int $user_id
 * @property Carbon $week_start
 * @property ?string $note
 */
class WeeklyMenu extends Model
{
    use AppartientAUtilisateur;

    /** @use HasFactory<WeeklyMenuFactory> */
    use HasFactory;

    use TracksAuthor;

    protected $fillable = ['week_start', 'note'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['week_start' => 'date'];
    }

    /**
     * @return HasMany<MenuItem, $this>
     */
    public function items(): HasMany
    {
        return $this->hasMany(MenuItem::class)->orderBy('day')->orderBy('id');
    }

    /**
     * Libellé de la semaine : « Semaine du 7 décembre 2026 ».
     */
    public function libelle(): string
    {
        return 'Semaine du '.$this->week_start->translatedFormat('j F Y');
    }
}
