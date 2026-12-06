<?php

namespace App\Models;

use Database\Factories\MenuItemFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use Laraskel\Users\Models\Concerns\TracksAuthor;

/**
 * Repas d'un menu de la semaine (FR-52) ; un repas libre (FR-53) n'a pas de
 * calories. L'isolation par utilisateur passe par le menu parent.
 *
 * @property int $id
 * @property int $weekly_menu_id
 * @property int $day
 * @property string $moment
 * @property string $description
 * @property ?int $indicative_kcal
 * @property bool $is_free_meal
 * @property-read WeeklyMenu $weeklyMenu
 */
class MenuItem extends Model
{
    /** @use HasFactory<MenuItemFactory> */
    use HasFactory;

    use TracksAuthor;

    /**
     * Jours de la semaine, 1 = lundi (ISO-8601).
     *
     * @var array<int, string>
     */
    public const JOURS = [1 => 'Lundi', 2 => 'Mardi', 3 => 'Mercredi', 4 => 'Jeudi', 5 => 'Vendredi', 6 => 'Samedi', 7 => 'Dimanche'];

    protected $fillable = ['day', 'moment', 'description', 'indicative_kcal', 'is_free_meal'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'day' => 'integer',
            'indicative_kcal' => 'integer',
            'is_free_meal' => 'boolean',
        ];
    }

    /**
     * Un repas libre n'est pas quantifié (FR-53).
     */
    protected static function booted(): void
    {
        static::saving(function (MenuItem $repas): void {
            if ($repas->is_free_meal) {
                $repas->indicative_kcal = null;
            }
        });
    }

    /**
     * @return BelongsTo<WeeklyMenu, $this>
     */
    public function weeklyMenu(): BelongsTo
    {
        return $this->belongsTo(WeeklyMenu::class);
    }

    /**
     * Date prévue du repas dans la semaine du menu.
     */
    public function datePrevue(): Carbon
    {
        return $this->weeklyMenu->week_start->copy()->addDays($this->day - 1);
    }
}
