<?php

namespace App\Services;

use App\Enums\Nutriment;
use App\Models\User;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Glucides, lipides et fibres manquants des aliments de la table de référence,
 * repris de la table officielle quand la correspondance est sûre (FR-82,
 * {@see Ciqual::correspondance()}). Seules les valeurs pour 100 g sont concernées ;
 * une valeur déjà présente n'est jamais remplacée. Relançable sans effet de plus.
 */
final class CompletionNutriments
{
    /**
     * @var array<string, array<string, ?float>>
     */
    private static array $dejaCherches = [];

    /**
     * Complète la table de l'utilisateur, ou de tous les comptes.
     *
     * @return array{completes: int, restants: int} aliments complétés, et aliments auxquels il manque encore une valeur
     */
    public static function completer(?User $utilisateur = null): array
    {
        $manquants = fn () => DB::table('reference_foods')
            ->when($utilisateur !== null, fn ($requete) => $requete->where('user_id', $utilisateur?->id));
        $completes = 0;

        DB::transaction(function () use ($manquants, &$completes): void {
            $manquants()
                ->whereNotNull('kcal_per_100')
                ->where(fn ($requete) => self::auMoinsUnVide($requete, fn (Nutriment $nutriment): string => $nutriment->pour100()))
                ->chunkById(200, function (Collection $aliments) use (&$completes): void {
                    foreach ($aliments as $aliment) {
                        $ajouts = array_filter(
                            self::valeurs($aliment->label, (float) $aliment->kcal_per_100, $aliment->protein_per_100 === null ? null : (float) $aliment->protein_per_100),
                            fn (?float $valeur, string $colonne): bool => $valeur !== null && $aliment->{$colonne} === null,
                            ARRAY_FILTER_USE_BOTH,
                        );

                        if ($ajouts !== []) {
                            DB::table('reference_foods')->where('id', $aliment->id)->update($ajouts);
                            $completes++;
                        }
                    }
                });
        });

        return [
            'completes' => $completes,
            'restants' => $manquants()->where(fn ($requete) => $requete
                ->where(fn ($pour100) => $pour100->whereNotNull('kcal_per_100')->where(fn ($vide) => self::auMoinsUnVide($vide, fn (Nutriment $nutriment): string => $nutriment->pour100())))
                ->orWhere(fn ($portion) => $portion->whereNotNull('kcal_per_unit')->where(fn ($vide) => self::auMoinsUnVide($vide, fn (Nutriment $nutriment): string => $nutriment->parPortion()))))
                ->count(),
        ];
    }

    /**
     * Valeurs pour 100 g de l'aliment officiel qui correspond sûrement, par
     * colonne ; toutes `null` sans correspondance ou sans valeur pour 100 g.
     *
     * @return array<string, ?float>
     */
    public static function valeurs(string $libelle, ?float $kcalPour100, ?float $proteinesPour100): array
    {
        return self::$dejaCherches[$libelle.'|'.$kcalPour100.'|'.$proteinesPour100] ??= self::chercher($libelle, $kcalPour100, $proteinesPour100);
    }

    /**
     * @return array<string, ?float>
     */
    private static function chercher(string $libelle, ?float $kcalPour100, ?float $proteinesPour100): array
    {
        $officiel = $kcalPour100 === null ? null : Ciqual::correspondance($libelle, $kcalPour100, $proteinesPour100);
        $valeurs = [];

        foreach (Nutriment::deduits() as $nutriment) {
            $valeurs[$nutriment->pour100()] = $officiel[$nutriment->cleOfficielle()] ?? null;
        }

        return $valeurs;
    }

    /**
     * @param  Builder  $requete
     * @param  callable(Nutriment): string  $colonne
     */
    private static function auMoinsUnVide($requete, callable $colonne): void
    {
        foreach (Nutriment::deduits() as $nutriment) {
            $requete->orWhereNull($colonne($nutriment));
        }
    }
}
