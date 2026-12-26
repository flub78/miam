<?php

namespace App\Filament\App\Widgets;

use App\Services\DailyBalance;
use Carbon\CarbonImmutable;
use Filament\Widgets\Widget;
use Laraskel\Charts\Widgets\Graphique;
use Livewire\Attributes\On;

/**
 * Budget du jour (FR-17) en anneau : ce qu'il reste à consommer, ou le dépassement.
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
        $calories = $bilan->caloriesDuJour($aujourdhui);

        return [
            'budget' => $budget,
            'calories' => $calories,
            'restant' => $bilan->restantDuJour($aujourdhui),
            'part' => $budget === null || $budget <= 0 ? 0 : min(100, (int) round(100 * $calories / $budget)),
        ];
    }
}
