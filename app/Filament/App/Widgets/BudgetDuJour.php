<?php

namespace App\Filament\App\Widgets;

use App\Models\Goal;
use App\Services\DailyBalance;
use App\Services\NutrientIntake;
use Carbon\CarbonImmutable;
use Filament\Widgets\Widget;
use Laraskel\Charts\Widgets\Graphique;
use Livewire\Attributes\On;

/**
 * Budget du jour (FR-17) en anneau : ce qu'il reste à consommer, ou le dépassement,
 * avec un repère aux calories visées (FR-67). Un anneau intérieur montre l'avancement
 * des protéines du jour vers la cible, sans jugement : seule leur moyenne se compare
 * à l'objectif (FR-68).
 */
class BudgetDuJour extends Widget
{
    protected static ?int $sort = 0;

    protected string $view = 'filament.app.widgets.budget-du-jour';

    /**
     * Recalcule après une écriture sur la même page (FR-32).
     */
    #[On(Graphique::EVENEMENT_RAFRAICHIR)]
    public function rafraichir(): void {}

    /**
     * @return array<string, mixed>
     */
    protected function getViewData(): array
    {
        $aujourdhui = CarbonImmutable::today();
        $bilan = DailyBalance::duJour($aujourdhui);
        $budget = $bilan->budgetDuJour($aujourdhui);
        $visees = $bilan->viseesDuJour($aujourdhui);
        $calories = $bilan->caloriesDuJour($aujourdhui);

        $proteines = $budget === null ? null : NutrientIntake::consommees($aujourdhui);
        $objectif = Goal::courant();
        // un minimum seul tient lieu de cible
        $cible = $objectif->protein_target_g ?? $objectif?->protein_minimum_g;
        $minimum = $objectif?->protein_target_g === null ? null : $objectif->protein_minimum_g;

        return [
            'budget' => $budget,
            'visees' => $visees,
            'calories' => $calories,
            'proteines' => $proteines === null ? null : (int) round($proteines['total']),
            'cibleProteines' => $cible,
            'partProteines' => $proteines === null || $cible === null || $cible <= 0 ? 0 : min(100, (int) round(100 * $proteines['total'] / $cible)),
            'repereProteines' => $minimum === null || $cible === null || $cible <= 0 ? null : (int) round(360 * min(1, $minimum / $cible)),
            'reservesProteines' => $proteines === null ? '' : NutrientIntake::reserves($proteines),
            'restant' => $bilan->restantDuJour($aujourdhui),
            'part' => $budget === null || $budget <= 0 ? 0 : min(100, (int) round(100 * $calories / $budget)),
            'repere' => $visees === null || $budget === null || $budget <= 0 ? null : (int) round(360 * min(1, $visees / $budget)),
        ];
    }
}
