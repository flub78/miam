<?php

namespace App\Filament\App\Widgets;

use App\Services\DailyBalance;
use Carbon\CarbonImmutable;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;
use Laraskel\Charts\Widgets\Graphique;
use Livewire\Attributes\On;

/**
 * Budget du jour (FR-17) et de la semaine en cours, du lundi au dimanche
 * (FR-31) : un écart ponctuel se lit dans la semaine plutôt que dans la seule
 * journée.
 */
class BudgetHebdomadaire extends StatsOverviewWidget
{
    protected static ?int $sort = 4;

    protected ?string $heading = 'Budget calorique';

    protected ?string $pollingInterval = null;

    /**
     * Recalcule après une écriture sur la même page (FR-32).
     */
    #[On(Graphique::EVENEMENT_RAFRAICHIR)]
    public function rafraichir(): void {}

    /**
     * @return list<Stat>
     */
    protected function getStats(): array
    {
        $bilan = DailyBalance::utilisateurCourant();
        $aujourdhui = CarbonImmutable::today();

        if ($bilan->budgetDuJour($aujourdhui) === null) {
            return [Stat::make('Budget', '—')->description('Fixez un objectif dans « Objectifs » pour suivre votre budget calorique.')];
        }

        $debut = $bilan->debutDeSemaine($aujourdhui);
        $joursEcoules = (int) $debut->diffInDays($aujourdhui) + 1;
        $semaine = $bilan->caloriesDeLaSemaine($aujourdhui);
        $budgetSemaine = (int) $bilan->budgetHebdomadaire($aujourdhui);
        $budgetAuJour = (int) $bilan->budgetDuJour($aujourdhui) * $joursEcoules;

        return [
            $this->statRestant('Reste aujourd\'hui', (int) $bilan->restantDuJour($aujourdhui), sprintf(
                '%s kcal consommées sur %s',
                $this->nombre($bilan->caloriesDuJour($aujourdhui)),
                $this->nombre((int) $bilan->budgetDuJour($aujourdhui)),
            )),
            $this->statRestant('Reste cette semaine', (int) $bilan->restantDeLaSemaine($aujourdhui), sprintf(
                '%s kcal sur %s depuis lundi %s',
                $this->nombre($semaine),
                $this->nombre($budgetSemaine),
                $debut->format('d/m'),
            )),
            Stat::make('Écart au rythme de la semaine', ($semaine > $budgetAuJour ? '+' : '').$this->nombre($semaine - $budgetAuJour).' kcal')
                ->description(sprintf('Budget cumulé sur %d jour(s) : %s kcal', $joursEcoules, $this->nombre($budgetAuJour)))
                ->color($semaine > $budgetAuJour ? 'warning' : 'success'),
        ];
    }

    private function statRestant(string $libelle, int $restant, string $detail): Stat
    {
        return Stat::make($libelle, $restant >= 0 ? $this->nombre($restant).' kcal' : 'Dépassé de '.$this->nombre(-$restant).' kcal')
            ->description($detail)
            ->color($restant >= 0 ? 'success' : 'danger');
    }

    private function nombre(int $valeur): string
    {
        return number_format($valeur, 0, ',', ' ');
    }
}
