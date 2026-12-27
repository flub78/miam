<?php

namespace App\Services;

use App\Models\Goal;
use App\Models\Meal;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;

/**
 * Bilan calorique : calories consommées par jour, budget restant du jour
 * (FR-17) et de la semaine (FR-31).
 *
 * Le budget d'un jour est celui de l'objectif en vigueur ce jour-là (objectifs
 * historisés, FR-9) ; avant le premier objectif, il n'y a pas de budget. La
 * semaine va du lundi au dimanche ; son budget est la somme des budgets de ses
 * jours, pour suivre un objectif qui change en cours de semaine.
 */
final class DailyBalance
{
    /**
     * @var array<string, int> date Y-m-d => calories du jour
     */
    private array $caloriesParJour;

    /**
     * @var Collection<int, Goal> objectifs du plus récent au plus ancien
     */
    private Collection $objectifs;

    /**
     * @param  Collection<int, Goal>  $objectifs
     * @param  Collection<int, Meal>  $repas
     */
    public function __construct(Collection $objectifs, Collection $repas)
    {
        $this->objectifs = $objectifs->sortByDesc(fn (Goal $objectif): string => $objectif->effective_from->toDateString().sprintf('%012d', $objectif->id))->values();
        $this->caloriesParJour = $repas
            ->groupBy(fn (Meal $unRepas): string => $unRepas->eaten_at->toDateString())
            ->map(fn (Collection $duJour): int => (int) $duJour->sum('estimated_kcal'))
            ->sortKeys()
            ->all();
    }

    /**
     * Bilan de l'utilisateur connecté (le global scope restreint à ses lignes).
     */
    public static function utilisateurCourant(): self
    {
        return new self(Goal::query()->get(), Meal::query()->get(['id', 'user_id', 'eaten_at', 'estimated_kcal']));
    }

    /**
     * Bilan de l'utilisateur connecté réduit aux repas d'un jour : suffit pour
     * le budget de ce jour-là, sans lire tout l'historique.
     */
    public static function duJour(CarbonInterface $jour): self
    {
        $debut = CarbonImmutable::parse($jour->toDateString());

        return new self(
            Goal::query()->get(),
            Meal::query()->whereBetween('eaten_at', [$debut, $debut->endOfDay()])->get(['id', 'user_id', 'eaten_at', 'estimated_kcal']),
        );
    }

    /**
     * @return array<string, int> date Y-m-d => calories du jour, jours sans repas exclus
     */
    public function caloriesParJour(): array
    {
        return $this->caloriesParJour;
    }

    public function premierJour(): ?CarbonImmutable
    {
        $premier = array_key_first($this->caloriesParJour);

        return $premier === null ? null : CarbonImmutable::parse($premier);
    }

    public function caloriesDuJour(CarbonInterface $jour): int
    {
        return $this->caloriesParJour[$jour->toDateString()] ?? 0;
    }

    /**
     * Budget quotidien de l'objectif en vigueur ce jour-là, `null` sans objectif.
     */
    public function budgetDuJour(CarbonInterface $jour): ?int
    {
        return $this->objectifDuJour($jour)?->daily_calorie_budget;
    }

    /**
     * Calories visées ce jour-là (FR-67), `null` si l'utilisateur n'en a pas fixé.
     */
    public function viseesDuJour(CarbonInterface $jour): ?int
    {
        return $this->objectifDuJour($jour)?->calorie_target_kcal;
    }

    private function objectifDuJour(CarbonInterface $jour): ?Goal
    {
        return $this->objectifs->first(fn (Goal $objectif): bool => $objectif->effective_from->toDateString() <= $jour->toDateString());
    }

    /**
     * Calories moyennes des jours notés de la semaine en cours, sans le jour
     * donné, encore incomplet ; `null` si aucun n'est noté.
     */
    public function moyenneDeLaSemaine(CarbonInterface $aujourdhui): ?int
    {
        $debut = $this->debutDeSemaine($aujourdhui)->toDateString();
        $jours = array_filter(
            $this->caloriesParJour,
            fn (string $jour): bool => $jour >= $debut && $jour < $aujourdhui->toDateString(),
            ARRAY_FILTER_USE_KEY,
        );

        return $jours === [] ? null : (int) round(array_sum($jours) / count($jours));
    }

    /**
     * Budget du jour moins les repas déjà enregistrés ce jour-là ; négatif en
     * cas de dépassement, `null` sans objectif.
     */
    public function restantDuJour(CarbonInterface $jour): ?int
    {
        $budget = $this->budgetDuJour($jour);

        return $budget === null ? null : $budget - $this->caloriesDuJour($jour);
    }

    /**
     * Lundi de la semaine du jour.
     */
    public function debutDeSemaine(CarbonInterface $jour): CarbonImmutable
    {
        return CarbonImmutable::parse($jour->toDateString())->startOfWeek(CarbonInterface::MONDAY);
    }

    /**
     * Budget de la semaine du jour : somme des budgets du lundi au dimanche,
     * `null` si aucun de ces jours n'a d'objectif.
     */
    public function budgetHebdomadaire(CarbonInterface $jour): ?int
    {
        $debut = $this->debutDeSemaine($jour);

        return $this->budgetCumule($debut, $debut->addDays(6));
    }

    /**
     * Somme des budgets quotidiens du premier au dernier jour inclus ; un jour
     * sans objectif compte pour zéro, `null` si aucun jour n'en a.
     */
    public function budgetCumule(CarbonInterface $premier, CarbonInterface $dernier): ?int
    {
        $total = null;

        for ($jour = CarbonImmutable::parse($premier->toDateString()); $jour->toDateString() <= $dernier->toDateString(); $jour = $jour->addDay()) {
            $budget = $this->budgetDuJour($jour);

            if ($budget !== null) {
                $total = ($total ?? 0) + $budget;
            }
        }

        return $total;
    }

    /**
     * Calories de la semaine du jour (lundi à dimanche).
     */
    public function caloriesDeLaSemaine(CarbonInterface $jour): int
    {
        $debut = $this->debutDeSemaine($jour);
        $total = 0;

        for ($i = 0; $i < 7; $i++) {
            $total += $this->caloriesDuJour($debut->addDays($i));
        }

        return $total;
    }

    public function restantDeLaSemaine(CarbonInterface $jour): ?int
    {
        $budget = $this->budgetHebdomadaire($jour);

        return $budget === null ? null : $budget - $this->caloriesDeLaSemaine($jour);
    }
}
