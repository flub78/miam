<?php

namespace App\Filament\App\Widgets;

use App\Services\DailyBalance;
use App\Services\ProteinIntake;
use Carbon\CarbonImmutable;
use Filament\Widgets\Widget;
use Laraskel\Charts\Widgets\Graphique;
use Livewire\Attributes\On;

/**
 * Budget du jour (FR-17) en anneau : ce qu'il reste à consommer, ou le dépassement,
 * avec un repère aux calories visées (FR-67) et les protéines du jour (FR-68).
 */
class BudgetDuJour extends Widget
{
    protected static ?int $sort = 2;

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

        $proteines = $budget === null ? null : ProteinIntake::consommees($aujourdhui);

        return [
            'budget' => $budget,
            'visees' => $visees,
            'calories' => $calories,
            'proteines' => $proteines === null ? null : (int) round($proteines['total']),
            'reservesProteines' => $proteines === null ? '' : ProteinIntake::reserves($proteines),
            'restant' => $bilan->restantDuJour($aujourdhui),
            'part' => $budget === null || $budget <= 0 ? 0 : min(100, (int) round(100 * $calories / $budget)),
            'repere' => $visees === null || $budget === null || $budget <= 0 ? null : (int) round(360 * min(1, $visees / $budget)),
        ];
    }
}
