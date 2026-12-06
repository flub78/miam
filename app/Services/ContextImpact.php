<?php

namespace App\Services;

use App\Models\Meal;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * Fréquence et impact calorique des repas par tag de contexte sur une période
 * (FR-50), comparés aux repas sans contexte, pour objectiver si un contexte
 * social freine la perte.
 */
final class ContextImpact
{
    /**
     * Libellé de la ligne des repas sans tag.
     */
    public const SANS_CONTEXTE = 'Sans contexte';

    /**
     * Clé d'une ligne du résultat : distincte pour l'absence de contexte, pour
     * qu'un tag libellé comme {@see self::SANS_CONTEXTE} garde sa propre ligne.
     */
    public static function cle(?string $contexte): string
    {
        return $contexte === null ? 'sans-contexte' : 'contexte:'.$contexte;
    }

    /**
     * Une ligne par contexte (la plus coûteuse d'abord), puis les repas sans
     * contexte. `ecart_moyen` compare la moyenne par repas à celle des repas sans
     * contexte (`null` pour cette dernière ligne ou sans référence). Les lignes
     * sont indexées par {@see self::cle()}.
     *
     * @param  Collection<int, Meal>  $repas  repas de l'utilisateur
     * @return array<string, array{contexte: string, repas: int, par_semaine: float, total_kcal: int, moyenne_kcal: int, ecart_moyen: ?int}>
     */
    public static function parContexte(Collection $repas, ?CarbonImmutable $debut, CarbonImmutable $fin): array
    {
        $dansLaPeriode = $repas->filter(fn (Meal $unRepas): bool => ($debut === null || $unRepas->eaten_at->greaterThanOrEqualTo($debut))
            && $unRepas->eaten_at->lessThanOrEqualTo($fin->endOfDay()));

        if ($dansLaPeriode->isEmpty()) {
            return [];
        }

        $premier = $debut ?? CarbonImmutable::parse($dansLaPeriode->min('eaten_at'))->startOfDay();
        $semaines = max(1.0, ($premier->diffInDays($fin) + 1) / 7);

        $groupes = $dansLaPeriode->groupBy(fn (Meal $unRepas): string => self::cle($unRepas->context_tag));
        $sansContexte = $groupes->pull(self::cle(null));
        $moyenneReference = $sansContexte === null ? null : (int) round((float) $sansContexte->avg('estimated_kcal'));

        $ligne = fn (string $contexte, Collection $duContexte, bool $estReference): array => [
            'contexte' => $contexte,
            'repas' => $duContexte->count(),
            'par_semaine' => round($duContexte->count() / $semaines, 1),
            'total_kcal' => (int) $duContexte->sum('estimated_kcal'),
            'moyenne_kcal' => (int) round((float) $duContexte->avg('estimated_kcal')),
            'ecart_moyen' => $estReference || $moyenneReference === null ? null : (int) round((float) $duContexte->avg('estimated_kcal')) - $moyenneReference,
        ];

        $lignes = $groupes
            ->map(fn (Collection $duContexte): array => $ligne((string) $duContexte->first()?->context_tag, $duContexte, false))
            ->sortByDesc('total_kcal')
            ->all();

        if ($sansContexte !== null) {
            $lignes[self::cle(null)] = $ligne(self::SANS_CONTEXTE, $sansContexte, true);
        }

        return $lignes;
    }
}
