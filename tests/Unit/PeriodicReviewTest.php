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
     * Pesées quotidiennes sur 40 jours, ou plus si `$pentes` remonte plus loin ; `$pentes` : kg par semaine à partir de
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

        for ($recul = max(40, ...array_keys($pentes)); $recul >= 0; $recul--) {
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
    private function bilan(Collection $pesees, ?Collection $repas = null, float $rythme = 0.45, int $budget = 1900, array $suspensions = [], ?string $dernier = null, int $intervalle = 21): PeriodicReview
    {
        return new PeriodicReview(
            new Goal(['target_rate_kg_per_week' => $rythme, 'daily_calorie_budget' => $budget, 'target_weight_kg' => 80]),
            new WeightTrend($pesees, new Collection($suspensions)),
            $repas ?? new Collection,
            $dernier === null ? null : CarbonImmutable::parse($dernier),
            $intervalle,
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

    /*
     * Scénario: Période observée par un bilan
     *   Étant donné un bilan précédent
     *   Quand je fais le bilan
     *   Alors il porte sur les trois dernières semaines si le précédent est plus récent
     *   Et sur tout le temps écoulé depuis le précédent s'il est plus ancien
     */
    public function test_un_bilan_recent_n_empeche_pas_de_regarder_trois_semaines(): void
    {
        $pesees = $this->pesees([40 => -0.25]);

        $this->assertSame('2026-11-10', $this->bilan($pesees, dernier: '2026-11-28')->debut->toDateString());
        $this->assertSame('2026-11-01', $this->bilan($pesees, dernier: '2026-11-01')->debut->toDateString());
    }

    /*
     * Scénario: Jours d'un voyage déclaré en suspension
     *   Étant donné un voyage déclaré en suspension, avec des repas copieux et des pesées hautes
     *   Et un bilan précédent assez ancien pour laisser trois semaines de suivi
     *   Quand je fais le bilan
     *   Alors les calories moyennes et la pente ignorent les jours du voyage
     */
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

        $bilan = $this->bilan($pesees, $repas, suspensions: [$voyage], dernier: '2026-11-01');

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

    /**
     * Perte au rythme visé, avec 1,5 kg pris pendant la suspension.
     *
     * @param  ?Collection<int, Meal>  $repas
     */
    private function bilanApresSuspension(string $du, string $au, ?Collection $repas = null, ?string $dernier = null): PeriodicReview
    {
        $pesees = $this->pesees([50 => -0.45])->each(function (WeighIn $pesee) use ($du): void {
            if ($pesee->measured_on->toDateString() >= $du) {
                $pesee->setRawAttributes([...$pesee->getAttributes(), 'weight_kg' => $pesee->getAttributes()['weight_kg'] + 1.5]);
            }
        });

        return $this->bilan($pesees, $repas, suspensions: [new SuspensionPeriod(['starts_on' => $du, 'ends_on' => $au, 'reason' => 'Voyage'])], dernier: $dernier);
    }

    /*
     * Scénario: Faire le bilan après une suspension où j'ai pris du poids
     *   Étant donné une perte au rythme visé avant et après un voyage déclaré en suspension
     *   Et 1,5 kg pris pendant ce voyage
     *   Quand je fais le bilan
     *   Alors il constate que mon poids évolue au rythme visé
     *   Et il ne propose pas de baisser mon budget
     */
    public function test_le_poids_pris_pendant_une_suspension_ne_fait_pas_baisser_le_budget(): void
    {
        $bilan = $this->bilanApresSuspension('2026-11-17', '2026-11-22', $this->repas(1900, 50), '2026-11-01');

        $this->assertEqualsWithDelta(-0.45, $bilan->pente, 0.02);
        $this->assertStringContainsString('au rythme visé', $bilan->analyse());
        $this->assertNull($bilan->budgetPropose());
        // 1 900 + 0,45 × 1 100
        $this->assertEqualsWithDelta(2395, $bilan->maintenanceObservee, 20);
    }

    /*
     * Scénario: Faire le bilan quand la suspension laisse trop peu de jours suivis
     *   Étant donné une suspension qui couvre plus de la moitié de la période du bilan
     *   Quand je fais le bilan
     *   Alors il ne conclut pas sur ma pente et ne propose aucun budget
     *   Et il explique que la suspension laisse trop peu de jours de suivi
     */
    public function test_une_longue_suspension_empeche_de_conclure_et_le_bilan_le_dit(): void
    {
        $bilan = $this->bilanApresSuspension('2026-11-14', '2026-11-26');

        $this->assertNull($bilan->pente);
        $this->assertNull($bilan->budgetPropose());
        $this->assertStringContainsString('la suspension laisse trop peu de jours de suivi', $bilan->analyse());
    }

    /*
     * Scénario: Lire le détail des semaines autour d'une suspension
     *   Étant donné un voyage déclaré en suspension, à cheval sur deux semaines, avec des repas copieux et du poids pris
     *   Quand je lis le bilan semaine par semaine
     *   Alors les deux semaines du voyage sont marquées comme suspendues, sans variation de poids ni ralentissement
     *   Et leurs calories et contextes ne comptent que les repas hors du voyage
     *   Et la semaine du retour, sans semaine complète à laquelle se comparer, n'a pas de variation non plus
     */
    public function test_les_semaines_signalent_la_suspension_et_ignorent_ses_donnees(): void
    {
        $repas = $this->repas(1900)->each(function (Meal $repas): void {
            if ($repas->eaten_at->toDateString() >= '2026-11-16' && $repas->eaten_at->toDateString() <= '2026-11-19') {
                $repas->fill(['estimated_kcal' => 4000, 'context_tag' => 'voyage']);
            }
        });

        [$depart, $retour, $suite] = $this->bilanApresSuspension('2026-11-16', '2026-11-19', $repas)->semaines();

        foreach ([$depart, $retour] as $semaine) {
            $this->assertSame([true, null, false, 1900, ''], [$semaine['suspendue'], $semaine['variation'], $semaine['ralentie'], $semaine['kcal'], $semaine['contextes']]);
        }
        $this->assertSame([false, null, false], [$suite['suspendue'], $suite['variation'], $suite['ralentie']]);
    }

    /*
     * Scénario: Refaire un bilan quelques jours après le précédent
     *   Étant donné un bilan fait il y a quatre jours, pour un intervalle de trois semaines
     *   Et une perte plus rapide que visé ces derniers jours
     *   Quand je refais le bilan
     *   Alors il répond qu'il est trop tôt et donne la date à partir de laquelle conclure
     *   Et il ne donne ni pente ni proposition de budget
     */
    public function test_un_bilan_refait_trop_tot_ne_conclut_pas(): void
    {
        $bilan = $this->bilan($this->pesees([40 => -0.45, 14 => -1.4]), $this->repas(1900), dernier: '2026-11-27');

        $this->assertNull($bilan->pente);
        $this->assertNull($bilan->budgetPropose());
        $this->assertStringContainsString('trop tôt', $bilan->analyse());
        $this->assertStringContainsString('à partir du 18/12/2026', $bilan->analyse());
    }

    /*
     * Scénario: Bilan toutes les deux semaines
     *   Étant donné un intervalle de deux semaines et un bilan fait il y a deux semaines
     *   Quand je fais le bilan à la date prévue
     *   Alors il conclut, sur trois semaines de suivi
     */
    public function test_un_intervalle_court_permet_quand_meme_de_conclure(): void
    {
        $pesees = $this->pesees([40 => -0.25]);

        $this->assertEqualsWithDelta(-0.25, $this->bilan($pesees, dernier: '2026-11-17', intervalle: 14)->pente, 0.02);
        $this->assertNull($this->bilan($pesees, dernier: '2026-11-18', intervalle: 14)->pente);
    }

    /*
     * Scénario: Suspension qui laisse moins de trois semaines de suivi
     *   Étant donné une seule journée de suspension
     *   Quand le bilan porte sur trois semaines, suspension comprise
     *   Alors il ne conclut pas
     *   Quand il porte sur un jour de plus
     *   Alors il conclut
     */
    public function test_il_faut_trois_semaines_de_suivi_hors_suspension_pour_conclure(): void
    {
        $this->assertNull($this->bilanApresSuspension('2026-11-20', '2026-11-20', dernier: '2026-11-10')->pente);
        $this->assertNotNull($this->bilanApresSuspension('2026-11-20', '2026-11-20', dernier: '2026-11-09')->pente);
    }

    /*
     * Scénario: Maintenance observée après une baisse passagère
     *   Étant donné une perte régulière, plus rapide les deux dernières semaines
     *   Quand je fais le bilan, que le précédent soit récent ou ancien
     *   Alors la maintenance observée est la même : elle porte toujours sur les 42 derniers jours
     *   Et elle reste loin de celle que donneraient les deux dernières semaines seules
     */
    public function test_la_maintenance_porte_sur_42_jours_quelle_que_soit_la_date_du_dernier_bilan(): void
    {
        $pesees = $this->pesees([60 => -0.45, 14 => -1.4]);
        $valeurs = [];

        foreach (['2026-11-27', '2026-11-10', '2026-10-05'] as $dernier) {
            $bilan = $this->bilan($pesees, $this->repas(1900, 60), dernier: $dernier);
            $this->assertSame('2026-10-20', $bilan->debutMaintenance->toDateString());
            $valeurs[] = $bilan->maintenanceObservee;
        }

        $this->assertCount(1, array_unique($valeurs));
        // deux semaines seules : 1 900 + 1,4 × 1 100 = 3 440 ; perte de fond : 2 395
        $this->assertGreaterThan(2395, $valeurs[0]);
        $this->assertLessThan(2900, $valeurs[0]);
    }

    /*
     * Scénario: Suivi trop court pour estimer la maintenance
     *   Étant donné un suivi commencé il y a 34 jours
     *   Quand je fais le bilan
     *   Alors la maintenance observée est absente, et le bilan dit combien de jours il faut
     *   Quand le suivi a commencé il y a 35 jours
     *   Alors elle est affichée
     */
    public function test_la_maintenance_exige_35_jours_de_suivi(): void
    {
        $pesees = $this->pesees([40 => -0.45]);

        $court = $this->bilan($pesees->take(-35)->values(), $this->repas(1900));
        $this->assertNull($court->maintenanceObservee);
        $this->assertStringContainsString('au moins 35 jours de suivi', (string) $court->maintenanceIndisponible());
        $this->assertStringContainsString('vous en avez 34', (string) $court->maintenanceIndisponible());

        $suffisant = $this->bilan($pesees->take(-36)->values(), $this->repas(1900));
        $this->assertEqualsWithDelta(2395, $suffisant->maintenanceObservee, 20);
        $this->assertNull($suffisant->maintenanceIndisponible());
    }

    /*
     * Scénario: Saisies insuffisantes pour estimer la maintenance
     *   Étant donné un suivi assez long
     *   Quand trop de jours n'ont aucun repas noté, ou que les pesées sont trop rares
     *   Alors le bilan dit laquelle des deux saisies manque
     */
    public function test_le_bilan_dit_pourquoi_la_maintenance_manque(): void
    {
        $pesees = $this->pesees([42 => -0.45]);

        $this->assertStringContainsString('repas', (string) $this->bilan($pesees, $this->repas(1900, 10))->maintenanceIndisponible());
        $this->assertStringContainsString('pesées', (string) $this->bilan($pesees->only([0, 41, 42])->values(), $this->repas(1900))->maintenanceIndisponible());
        $this->assertStringContainsString('vraisemblable', (string) $this->bilan($pesees, $this->repas(300))->maintenanceIndisponible());
    }

    /*
     * Scénario: Pente indicative quand le bilan ne conclut pas
     *   Étant donné un bilan refait quatre jours après le précédent
     *   Quand le suivi est assez long
     *   Alors une pente indicative est donnée sur les 42 derniers jours
     *   Quand le suivi dure depuis moins de trois semaines
     *   Alors aucune pente n'est donnée
     */
    public function test_une_pente_indicative_remplace_celle_d_un_bilan_trop_recent(): void
    {
        $pesees = $this->pesees([60 => -0.45]);

        $bilan = $this->bilan($pesees, dernier: '2026-11-27');
        $this->assertNull($bilan->pente);
        $this->assertEqualsWithDelta(-0.45, $bilan->penteIndicative, 0.02);
        $this->assertSame(42, $bilan->joursIndicatifs());
        $this->assertNull($bilan->budgetPropose());

        $this->assertNull($this->bilan($pesees->take(-20)->values(), dernier: '2026-11-27')->penteIndicative);
    }

    /*
     * Scénario: Pas de pente indicative quand le bilan conclut
     *   Étant donné un suivi régulier et un bilan fait à la date prévue
     *   Quand je fais le bilan
     *   Alors seule la pente de la période est donnée
     */
    public function test_pas_de_pente_indicative_quand_le_bilan_conclut(): void
    {
        $bilan = $this->bilan($this->pesees([60 => -0.45]));

        $this->assertNotNull($bilan->pente);
        $this->assertNull($bilan->penteIndicative);
    }
}
