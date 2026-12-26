<?php

namespace Tests\Unit;

use App\Enums\Sex;
use App\Models\Goal;
use App\Models\Meal;
use App\Models\SuspensionPeriod;
use App\Models\WeighIn;
use App\Services\PeriodicReview;
use App\Services\WeightTrend;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Tests\TestCase;

/**
 * Calculs du bilan (FR-38 à FR-40, FR-43), au 1er décembre 2026.
 */
class PeriodicReviewTest extends TestCase
{
    private const AUJOURDHUI = '2026-12-01';

    /**
     * Pesées quotidiennes sur 40 jours ; `$pentes` : kg par semaine à partir de
     * chaque recul en jours.
     *
     * @param  array<int, float>  $pentes
     * @return Collection<int, WeighIn>
     */
    private function pesees(array $pentes): Collection
    {
        $poids = 90.0;
        $pesees = [];
        $pente = 0.0;

        for ($recul = 40; $recul >= 0; $recul--) {
            $pente = $pentes[$recul] ?? $pente;
            $poids += $pente / 7;
            $pesee = new WeighIn(['measured_on' => CarbonImmutable::parse(self::AUJOURDHUI)->subDays($recul)->toDateString()]);
            $pesee->setRawAttributes([...$pesee->getAttributes(), 'weight_kg' => $poids]);
            $pesees[] = $pesee;
        }

        return new Collection($pesees);
    }

    /**
     * Un repas par jour noté.
     *
     * @return Collection<int, Meal>
     */
    private function repas(int $kcal, int $jours = 40): Collection
    {
        return Collection::times($jours, fn (int $recul): Meal => new Meal([
            'eaten_at' => CarbonImmutable::parse(self::AUJOURDHUI)->subDays($recul)->setTime(12, 0), 'estimated_kcal' => $kcal, 'moment' => 'Déjeuner',
        ]));
    }

    /**
     * @param  Collection<int, WeighIn>  $pesees
     * @param  ?Collection<int, Meal>  $repas
     * @param  list<SuspensionPeriod>  $suspensions
     */
    private function bilan(Collection $pesees, ?Collection $repas = null, float $rythme = 0.45, int $budget = 1900, array $suspensions = [], ?string $dernier = null): PeriodicReview
    {
        return new PeriodicReview(
            new Goal(['target_rate_kg_per_week' => $rythme, 'daily_calorie_budget' => $budget, 'target_weight_kg' => 80]),
            new WeightTrend($pesees, new Collection($suspensions)),
            $repas ?? new Collection,
            $dernier === null ? null : CarbonImmutable::parse($dernier),
            21,
            CarbonImmutable::parse(self::AUJOURDHUI),
            Sex::Homme,
        );
    }

    public function test_une_perte_trop_lente_et_persistante_propose_150_kcal_de_moins(): void
    {
        $bilan = $this->bilan($this->pesees([40 => -0.25]), $this->repas(1900));

        $this->assertSame('2026-11-10', $bilan->debut->toDateString());
        $this->assertEqualsWithDelta(-0.25, $bilan->pente, 0.02);
        $this->assertSame(-0.45, $bilan->penteVisee);
        $this->assertSame(1750, $bilan->budgetPropose());
        $this->assertStringContainsString('moins vite que visé, de façon persistante', $bilan->analyse());
        // 1 900 + 0,25 × 1 100
        $this->assertEqualsWithDelta(2175, $bilan->maintenanceObservee, 20);
    }

    public function test_une_perte_trop_rapide_propose_de_manger_plus(): void
    {
        $this->assertSame(2050, $this->bilan($this->pesees([40 => -1.0]))->budgetPropose());
    }

    public function test_un_ecart_faible_ou_corrige_recemment_ne_propose_rien(): void
    {
        $faible = $this->bilan($this->pesees([40 => -0.40]));
        $this->assertNull($faible->budgetPropose());
        $this->assertStringContainsString('au rythme visé', $faible->analyse());

        $corrige = $this->bilan($this->pesees([40 => 0.3, 16 => -0.45]));
        $this->assertGreaterThanOrEqual(0.15, $corrige->ecart());
        $this->assertNull($corrige->budgetPropose());
        $this->assertStringContainsString('seconde moitié', $corrige->analyse());
    }

    public function test_le_budget_n_est_pas_baisse_quand_il_est_deja_depasse(): void
    {
        $bilan = $this->bilan($this->pesees([40 => -0.1]), $this->repas(2300));

        $this->assertNull($bilan->budgetPropose());
        $this->assertStringContainsString('2 300 kcal par jour, au-dessus de votre budget', $bilan->analyse());
    }

    public function test_le_budget_propose_respecte_le_plancher(): void
    {
        $pesees = $this->pesees([40 => 0.0]);

        $this->assertSame(1500, $this->bilan($pesees, budget: 1550)->budgetPropose());
        $minimum = $this->bilan($pesees, budget: 1500);
        $this->assertNull($minimum->budgetPropose());
        $this->assertStringContainsString('déjà au minimum conseillé', $minimum->analyse());
    }

    public function test_trop_peu_de_pesees_ne_donne_ni_pente_ni_proposition(): void
    {
        $bilan = $this->bilan($this->pesees([40 => -0.25])->take(-4)->values(), $this->repas(1900));

        $this->assertNull($bilan->pente);
        $this->assertNull($bilan->budgetPropose());
        $this->assertNull($bilan->maintenanceObservee);
        $this->assertStringContainsString('Pas assez de pesées', $bilan->analyse());
    }

    public function test_des_pesees_groupees_sur_quelques_jours_ne_suffisent_pas(): void
    {
        $this->assertNull($this->bilan($this->pesees([40 => -0.25])->take(-8)->values())->pente);
    }

    public function test_des_repas_trop_peu_notes_ne_donnent_ni_moyenne_ni_maintenance(): void
    {
        $bilan = $this->bilan($this->pesees([40 => -0.25]), $this->repas(1900, 10));

        $this->assertNull($bilan->consommationMoyenne);
        $this->assertNull($bilan->maintenanceObservee);
        $this->assertStringContainsString('trop peu notés', $bilan->analyse());
    }

    public function test_un_bilan_recent_n_empeche_pas_de_regarder_deux_semaines(): void
    {
        $pesees = $this->pesees([40 => -0.25]);

        $this->assertSame('2026-11-17', $this->bilan($pesees, dernier: '2026-11-28')->debut->toDateString());
        $this->assertSame('2026-11-01', $this->bilan($pesees, dernier: '2026-11-01')->debut->toDateString());
    }

    public function test_les_jours_de_suspension_sont_exclus(): void
    {
        $voyage = new SuspensionPeriod(['starts_on' => '2026-11-15', 'ends_on' => '2026-11-19', 'reason' => 'Voyage']);
        $repas = $this->repas(1900)->each(function (Meal $repas) use ($voyage): void {
            $repas->estimated_kcal = $voyage->couvre($repas->eaten_at) ? 5000 : 1900;
        });
        $pesees = $this->pesees([40 => -0.45])->each(function (WeighIn $pesee) use ($voyage): void {
            if ($voyage->couvre($pesee->measured_on)) {
                $pesee->setRawAttributes([...$pesee->getAttributes(), 'weight_kg' => 95]);
            }
        });

        $bilan = $this->bilan($pesees, $repas, suspensions: [$voyage]);

        $this->assertSame(1900, $bilan->consommationMoyenne);
        $this->assertEqualsWithDelta(-0.45, $bilan->pente, 0.05);
    }

    public function test_les_semaines_rapprochent_ralentissement_et_contextes(): void
    {
        $repas = $this->repas(1900);
        $repas->first(fn (Meal $unRepas): bool => $unRepas->eaten_at->isSameDay(CarbonImmutable::parse('2026-11-28')))->context_tag = 'aéroclub';

        $semaines = $this->bilan($this->pesees([40 => -0.45, 6 => 0.6]), $repas)->semaines();

        $this->assertCount(3, $semaines);
        $this->assertSame(['aéroclub × 1', true], [$semaines[2]['contextes'], $semaines[2]['ralentie']]);
        $this->assertSame(['', false], [$semaines[1]['contextes'], $semaines[1]['ralentie']]);
        $this->assertSame('2026-11-25', $semaines[2]['debut']->toDateString());
    }
}
