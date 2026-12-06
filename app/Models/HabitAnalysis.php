<?php

namespace App\Models;

use App\Models\Concerns\AppartientAUtilisateur;
use Database\Factories\HabitAnalysisFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Laraskel\Users\Models\Concerns\TracksAuthor;

/**
 * Analyse des habitudes de l'utilisateur (FR-49) : un document vivant en
 * Markdown, unique par utilisateur, qu'il complète au fil du suivi et que
 * l'assistant lit (FR-45).
 *
 * @property int $id
 * @property int $user_id
 * @property string $body
 * @property Carbon $updated_at
 */
class HabitAnalysis extends Model
{
    use AppartientAUtilisateur;

    /** @use HasFactory<HabitAnalysisFactory> */
    use HasFactory;

    use TracksAuthor;

    protected $fillable = ['body'];

    /**
     * Plan proposé pour un document encore vide.
     */
    public const MODELE = "## Freins identifiés\n\n- \n\n## Leviers / points d'appui\n\n- \n\n## Hypothèses à tester\n\n- \n\n## Stratégies\n\n- \n";
}
