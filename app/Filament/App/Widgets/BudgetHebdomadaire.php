<?php

namespace App\Filament\App\Widgets;

use App\Enums\NiveauObjectif;
use App\Services\DailyBalance;
use App\Services\Nombre;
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
    protected static ?int $sort = 9;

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
        $budgetAuJour = (int) $bilan->budgetCumule($debut, $aujourdhui);

        return array_filter([
            $this->statRestant('Reste aujourd\'hui', (int) $bilan->restantDuJour($aujourdhui), sprintf(
                '%s kcal consommées sur %s',
                Nombre::entier($bilan->caloriesDuJour($aujourdhui)),
                Nombre::entier((int) $bilan->budgetDuJour($aujourdhui)),
            )),
            $this->statRestant('Reste cette semaine', (int) $bilan->restantDeLaSemaine($aujourdhui), sprintf(
                '%s kcal sur %s depuis lundi %s',
                Nombre::entier($semaine),
                Nombre::entier($budgetSemaine),
                $debut->format('d/m'),
            )),
            Stat::make('Écart au rythme de la semaine', Nombre::entier($semaine - $budgetAuJour, signe: true).' kcal')
                ->description(sprintf('Budget cumulé sur %d jour(s) : %s kcal', $joursEcoules, Nombre::entier($budgetAuJour)))
                ->color($semaine > $budgetAuJour ? 'warning' : 'success'),
            $this->statMoyenne($bilan, $aujourdhui),
        ]);
    }

    /**
     * Moyenne quotidienne de la semaine face aux deux niveaux (FR-67) ; absente
     * si l'utilisateur n'a pas fixé de calories visées.
     */
    private function statMoyenne(DailyBalance $bilan, CarbonImmutable $aujourdhui): ?Stat
    {
        $visees = $bilan->viseesDuJour($aujourdhui);

        if ($visees === null) {
            return null;
        }

        $budget = (int) $bilan->budgetDuJour($aujourdhui);
        $moyenne = $bilan->moyenneDeLaSemaine($aujourdhui);

        $niveau = $moyenne === null ? null : NiveauObjectif::calories($moyenne, $visees, $budget);
        $constat = match ($niveau) {
            NiveauObjectif::Atteint => 'Objectif atteint. ',
            NiveauObjectif::Acceptable => 'Dans le budget. ',
            NiveauObjectif::HorsLimite => 'Au-dessus du budget. ',
            null => '',
        };

        return Stat::make('Moyenne des jours passés de la semaine', $moyenne === null ? '—' : Nombre::entier($moyenne).' kcal/jour')
            ->description($constat.sprintf('Visé : %s kcal, budget : %s kcal', Nombre::entier($visees), Nombre::entier($budget)))
            ->color($niveau?->couleur() ?? 'gray');
    }

    private function statRestant(string $libelle, int $restant, string $detail): Stat
    {
        return Stat::make($libelle, $restant >= 0 ? Nombre::entier($restant).' kcal' : 'Dépassé de '.Nombre::entier(-$restant).' kcal')
            ->description($detail)
            ->color($restant >= 0 ? 'success' : 'danger');
    }
}
