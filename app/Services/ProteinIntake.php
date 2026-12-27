<?php

namespace App\Services;

use App\Models\Meal;
use App\Models\SuspensionPeriod;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;

/**
 * Protéines consommées (FR-68) : total d'un jour et moyenne d'une période.
 *
 * Seule la moyenne se compare à l'objectif. Un jour dont un repas n'a pas ses
 * protéines est « incomplet » : il est exclu de la moyenne, qu'il baisserait à
 * tort, et compté à part. Les jours de suspension sont ignorés (FR-61).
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
     * @var array<string, array{total: float, incomplets: int}> date Y-m-d => protéines et repas sans protéines
     */
    private array $parJour;

    /**
     * @param  Collection<int, Meal>  $repas
     * @param  Collection<int, SuspensionPeriod>  $suspensions
     */
    public function __construct(Collection $repas, Collection $suspensions)
    {
        $this->parJour = $repas
            ->reject(fn (Meal $unRepas): bool => $suspensions->contains(fn (SuspensionPeriod $suspension): bool => $suspension->couvre($unRepas->eaten_at)))
            ->groupBy(fn (Meal $unRepas): string => $unRepas->eaten_at->toDateString())
            ->map(fn (Collection $duJour): array => [
                'total' => (float) $duJour->sum(fn (Meal $unRepas): float => (float) $unRepas->protein_g),
                'incomplets' => $duJour->whereNull('protein_g')->count(),
            ])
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
                ->get(['id', 'user_id', 'eaten_at', 'protein_g']),
            SuspensionPeriod::query()->get(),
        );
    }

    /**
     * @return array{total: float, incomplets: int} protéines du jour, et nombre de repas sans protéines
     */
    public function duJour(CarbonInterface $jour): array
    {
        return $this->parJour[$jour->toDateString()] ?? ['total' => 0.0, 'incomplets' => 0];
    }

    /**
     * Moyenne des jours complets, du premier au dernier jour inclus.
     *
     * @return array{moyenne: ?int, complets: int, incomplets: int} `moyenne` est `null` sans jour complet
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
            'incomplets' => count($jours) - count($complets),
        ];
    }

    /**
     * Moyenne des {@see self::JOURS_MOYENNE} derniers jours terminés.
     *
     * @return array{moyenne: ?int, complets: int, incomplets: int}
     */
    public function moyenneRecente(CarbonInterface $aujourdhui): array
    {
        $jour = CarbonImmutable::parse($aujourdhui->toDateString());

        return $this->moyenne($jour->subDays(self::JOURS_MOYENNE), $jour->subDay());
    }
}
