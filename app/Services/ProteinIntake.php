<?php

namespace App\Services;

use App\Models\Meal;
use App\Models\ReferenceFood;
use App\Models\SuspensionPeriod;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Support\Collection;

/**
 * Protéines consommées (FR-68) : total d'un jour et moyenne d'une période.
 *
 * Seule la moyenne se compare à l'objectif. Les protéines d'un repas enregistré
 * sans elles sont estimées d'après ses aliments ({@see NutrientEstimator}, FR-72)
 * et comptées à part. Un jour dont un repas ne peut pas l'être est « incomplet » :
 * il est exclu de la moyenne, qu'il baisserait à tort. Les jours de suspension sont ignorés (FR-61).
 */
final class ProteinIntake
{
    /**
     * Jours terminés sur lesquels porte la moyenne affichée.
     */
    public const JOURS_MOYENNE = 7;

    /**
     * Jours complets sans lesquels une moyenne n'est pas comparée à l'objectif.
     */
    public const JOURS_POUR_JUGER = 4;

    /**
     * Colonnes d'un repas nécessaires au calcul.
     */
    public const COLONNES = ['id', 'user_id', 'eaten_at', 'description', 'estimated_kcal', 'protein_g'];

    /**
     * @var array<string, array{total: float, estimes: int, incomplets: int}> date Y-m-d => protéines, repas estimés et repas sans protéines
     */
    private array $parJour;

    /**
     * @param  Collection<int, Meal>  $repas
     * @param  Collection<int, SuspensionPeriod>  $suspensions
     * @param  ?NutrientEstimator  $estimateur  sans lui, un repas sans protéines n'est pas estimé
     */
    public function __construct(Collection $repas, Collection $suspensions, ?NutrientEstimator $estimateur = null)
    {
        if ($estimateur !== null) {
            (new EloquentCollection($repas->whereNull('protein_g')))->loadMissing('items');
        }

        $this->parJour = $repas
            ->reject(fn (Meal $unRepas): bool => $suspensions->contains(fn (SuspensionPeriod $suspension): bool => $suspension->couvre($unRepas->eaten_at)))
            ->groupBy(fn (Meal $unRepas): string => $unRepas->eaten_at->toDateString())
            ->map(function (Collection $duJour) use ($estimateur): array {
                $sansProteines = $duJour->whereNull('protein_g');
                $estimations = $sansProteines->map(fn (Meal $unRepas): ?float => $estimateur?->estimer($unRepas))->whereNotNull();

                return [
                    'total' => (float) $duJour->sum(fn (Meal $unRepas): float => (float) $unRepas->protein_g) + (float) $estimations->sum(),
                    'estimes' => $estimations->count(),
                    'incomplets' => $sansProteines->count() - $estimations->count(),
                ];
            })
            ->all();
    }

    /**
     * Protéines de l'utilisateur connecté, aujourd'hui et sur la période de la moyenne.
     */
    public static function utilisateurCourant(CarbonInterface $aujourdhui): self
    {
        $jour = CarbonImmutable::parse($aujourdhui->toDateString());

        return new self(
            Meal::query()
                ->whereBetween('eaten_at', [$jour->subDays(self::JOURS_MOYENNE), $jour->endOfDay()])
                ->get(self::COLONNES),
            SuspensionPeriod::query()->get(),
            new NutrientEstimator(ReferenceFood::query()->get()),
        );
    }

    /**
     * @return array{total: float, estimes: int, incomplets: int} protéines du jour, nombre de repas estimés et de repas sans protéines
     */
    public function duJour(CarbonInterface $jour): array
    {
        return $this->parJour[$jour->toDateString()] ?? ['total' => 0.0, 'estimes' => 0, 'incomplets' => 0];
    }

    /**
     * Protéines d'un jour de l'utilisateur connecté, suspension ou non : elles
     * accompagnent les calories du jour, qui en tiennent compte aussi.
     *
     * @return array{total: float, estimes: int, incomplets: int}
     */
    public static function consommees(CarbonInterface $jour): array
    {
        $debut = CarbonImmutable::parse($jour->toDateString());

        return (new self(
            Meal::query()->whereBetween('eaten_at', [$debut, $debut->endOfDay()])->get(self::COLONNES),
            new Collection,
            new NutrientEstimator(ReferenceFood::query()->get()),
        ))->duJour($debut);
    }

    /**
     * Ce qui rend le total d'un jour incertain, en clair ; chaîne vide sinon.
     *
     * @param  array{total: float, estimes: int, incomplets: int}  $duJour
     */
    public static function reserves(array $duJour): string
    {
        return implode(' ', array_filter([
            $duJour['estimes'] === 0 ? null : sprintf('Dont %d repas estimé(s) d\'après les aliments.', $duJour['estimes']),
            $duJour['incomplets'] === 0 ? null : sprintf('%d repas sans protéines, non estimable(s).', $duJour['incomplets']),
        ]));
    }

    /**
     * Moyenne des jours complets, du premier au dernier jour inclus ; `estimes`
     * compte ceux dont un repas au moins est estimé.
     *
     * @return array{moyenne: ?int, complets: int, estimes: int, incomplets: int} `moyenne` est `null` sans jour complet
     */
    public function moyenne(CarbonInterface $premier, CarbonInterface $dernier): array
    {
        $jours = array_filter(
            $this->parJour,
            fn (string $jour): bool => $jour >= $premier->toDateString() && $jour <= $dernier->toDateString(),
            ARRAY_FILTER_USE_KEY,
        );
        $complets = array_filter($jours, fn (array $jour): bool => $jour['incomplets'] === 0);

        return [
            'moyenne' => $complets === [] ? null : (int) round(array_sum(array_column($complets, 'total')) / count($complets)),
            'complets' => count($complets),
            'estimes' => count(array_filter($complets, fn (array $jour): bool => $jour['estimes'] > 0)),
            'incomplets' => count($jours) - count($complets),
        ];
    }

    /**
     * Moyenne des {@see self::JOURS_MOYENNE} derniers jours terminés.
     *
     * @return array{moyenne: ?int, complets: int, estimes: int, incomplets: int}
     */
    public function moyenneRecente(CarbonInterface $aujourdhui): array
    {
        $jour = CarbonImmutable::parse($aujourdhui->toDateString());

        return $this->moyenne($jour->subDays(self::JOURS_MOYENNE), $jour->subDay());
    }
}
