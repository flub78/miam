<?php

namespace Tests\Unit;

use App\Models\Goal;
use App\Models\Meal;
use App\Services\DailyBalance;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Tests\TestCase;

/**
 * Budget restant du jour (FR-17) et de la semaine (FR-31).
 */
class DailyBalanceTest extends TestCase
{
    private function objectif(string $depuis, int $budget, int $id = 1): Goal
    {
        $objectif = new Goal(['effective_from' => $depuis, 'daily_calorie_budget' => $budget]);
        $objectif->id = $id;

        return $objectif;
    }

    private function repas(string $instant, int $kcal): Meal
    {
        return new Meal(['eaten_at' => $instant, 'estimated_kcal' => $kcal]);
    }

    private function jour(string $date): CarbonImmutable
    {
        return CarbonImmutable::parse($date);
    }

    public function test_le_restant_du_jour_deduit_les_repas_de_ce_jour_seulement(): void
    {
        $bilan = new DailyBalance(
            collect([$this->objectif('2026-11-01', 1800)]),
            collect([$this->repas('2026-12-02 08:00', 400), $this->repas('2026-12-02 12:30', 700), $this->repas('2026-12-01 20:00', 900)]),
        );

        $this->assertSame(1100, $bilan->caloriesDuJour($this->jour('2026-12-02')));
        $this->assertSame(700, $bilan->restantDuJour($this->jour('2026-12-02')));
        $this->assertSame(1800, $bilan->restantDuJour($this->jour('2026-12-03')));
    }

    public function test_un_depassement_donne_un_restant_negatif(): void
    {
        $bilan = new DailyBalance(collect([$this->objectif('2026-11-01', 1800)]), collect([$this->repas('2026-12-02 20:00', 2100)]));

        $this->assertSame(-300, $bilan->restantDuJour($this->jour('2026-12-02')));
    }

    public function test_le_budget_est_celui_de_l_objectif_en_vigueur_ce_jour_la(): void
    {
        $bilan = new DailyBalance(
            collect([$this->objectif('2026-11-01', 1800, 1), $this->objectif('2026-12-01', 1600, 2)]),
            new Collection,
        );

        $this->assertNull($bilan->budgetDuJour($this->jour('2026-10-31')));
        $this->assertNull($bilan->restantDuJour($this->jour('2026-10-31')));
        $this->assertSame(1800, $bilan->budgetDuJour($this->jour('2026-11-30')));
        $this->assertSame(1600, $bilan->budgetDuJour($this->jour('2026-12-01')));
    }

    public function test_la_semaine_va_du_lundi_au_dimanche_et_son_budget_vaut_sept_jours(): void
    {
        // jeudi 3 décembre 2026 : semaine du lundi 30/11 au dimanche 06/12
        $bilan = new DailyBalance(
            collect([$this->objectif('2026-11-01', 2000)]),
            collect([
                $this->repas('2026-11-29 20:00', 3000), // dimanche précédent : hors semaine
                $this->repas('2026-11-30 12:00', 2200),
                $this->repas('2026-12-03 12:00', 1500),
                $this->repas('2026-12-06 21:00', 800),
                $this->repas('2026-12-07 08:00', 500), // lundi suivant : hors semaine
            ]),
        );
        $jeudi = $this->jour('2026-12-03');

        $this->assertSame('2026-11-30', $bilan->debutDeSemaine($jeudi)->toDateString());
        $this->assertSame(14000, $bilan->budgetHebdomadaire($jeudi));
        $this->assertSame(4500, $bilan->caloriesDeLaSemaine($jeudi));
        $this->assertSame(9500, $bilan->restantDeLaSemaine($jeudi));
    }

    public function test_un_changement_d_objectif_en_cours_de_semaine_compte_jour_par_jour(): void
    {
        // lundi 30/11 et mardi 01/12 à 2 000, puis 1 600 à partir du mercredi 02/12
        $bilan = new DailyBalance(collect([$this->objectif('2026-11-01', 2000, 1), $this->objectif('2026-12-02', 1600, 2)]), collect());
        $jeudi = $this->jour('2026-12-03');

        $this->assertSame(2 * 2000 + 5 * 1600, $bilan->budgetHebdomadaire($jeudi));
        $this->assertSame(2 * 2000 + 2 * 1600, $bilan->budgetCumule($bilan->debutDeSemaine($jeudi), $jeudi));

        // premier objectif en milieu de semaine : les jours d'avant ne comptent pas
        $nouveau = new DailyBalance(collect([$this->objectif('2026-12-02', 1600)]), collect());
        $this->assertSame(5 * 1600, $nouveau->budgetHebdomadaire($jeudi));
        $this->assertNull($nouveau->budgetCumule($this->jour('2026-11-23'), $this->jour('2026-11-29')));
    }

    public function test_sans_objectif_ni_repas_aucun_budget_n_est_invente(): void
    {
        $bilan = new DailyBalance(new Collection, new Collection);

        $this->assertNull($bilan->premierJour());
        $this->assertSame(0, $bilan->caloriesDeLaSemaine($this->jour('2026-12-03')));
        $this->assertNull($bilan->budgetHebdomadaire($this->jour('2026-12-03')));
        $this->assertNull($bilan->restantDeLaSemaine($this->jour('2026-12-03')));
    }
}
