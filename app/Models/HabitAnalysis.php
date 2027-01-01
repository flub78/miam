<?php

namespace App\Models;

use App\Models\Concerns\AppartientAUtilisateur;
use Database\Factories\HabitAnalysisFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Laraskel\Markdown\Textes\CatalogueTextes;
use Laraskel\Markdown\Textes\TypeTexte;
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

    /** Nom du texte auprès de la brique `laraskel-markdown`. */
    public const TEXTE = 'analyse-habitudes';

    protected $fillable = ['body'];

    /**
     * Plan proposé pour un document encore vide.
     */
    public const MODELE = "## Freins identifiés\n\n- \n\n## Leviers / points d'appui\n\n- \n\n## Hypothèses à tester\n\n- \n\n## Stratégies\n\n- \n";

    /**
     * Le document de l'utilisateur connecté, que lui seul lit et modifie (FR-5).
     */
    public static function declarerTexte(CatalogueTextes $textes): void
    {
        $proprietaire = fn (?User $compte, self $analyse): bool => $compte !== null && $analyse->user_id === $compte->id;

        $textes->declarer(new TypeTexte(
            type: self::TEXTE,
            modele: self::class,
            colonne: 'body',
            lire: $proprietaire,
            modifier: $proprietaire,
            trouver: fn (?User $compte): ?self => $compte?->habitAnalysis()->firstOrNew(),
            depart: self::MODELE,
            obligatoire: true,
            outils: ['gras', 'italique', 'lien', 'titre', 'puces', 'numeros', 'annuler'],
        ));
    }
}
