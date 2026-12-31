<?php

namespace Tests\Feature;

use App\Enums\ActivityLevel;
use App\Enums\DecisionBilan;
use App\Enums\Sex;
use App\Filament\App\Pages\Bilan;
use App\Filament\App\Pages\Objectifs;
use App\Filament\App\Resources\JournalEntries\JournalEntryResource;
use App\Filament\App\Widgets\RappelBilan;
use App\Models\Goal;
use App\Models\JournalEntry;
use App\Models\Meal;
use App\Models\Profile;
use App\Models\Review;
use App\Models\SuspensionPeriod;
use App\Models\TrackingSettings;
use App\Models\User;
use App\Models\WeighIn;
use App\Services\PeriodicReview;
use App\Services\ReviewSchedule;
use Carbon\CarbonImmutable;
use Filament\Actions\Testing\TestAction;
use Illuminate\Support\Carbon;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Bilan périodique (CU-3, FR-37 à FR-43) : rappel, report, décision, clôture,
 * décalage après une suspension.
 */
class BilanTest extends TestCase
{
    private User $utilisateur;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-12-01 08:00');
        $this->utilisateur = User::factory()->create();
        $this->actingAs($this->utilisateur);
    }

    private function objectif(string $depuis = '2026-10-01'): Goal
    {
        return Goal::factory()->for($this->utilisateur)->create([
            'effective_from' => $depuis, 'target_weight_kg' => 80, 'target_rate_kg_per_week' => 0.5,
            'daily_calorie_budget' => 1900, 'protein_target_g' => 120,
        ]);
    }

    /**
     * Poids stable et 1 900 kcal par jour sur 42 jours : perte trop lente.
     */
    private function suiviStable(int $jours = 42): void
    {
        foreach (range(0, $jours) as $recul) {
            WeighIn::factory()->for($this->utilisateur)->create(['measured_on' => today()->subDays($recul)->toDateString(), 'weight_kg' => 90]);
            Meal::factory()->for($this->utilisateur)->create(['eaten_at' => today()->subDays($recul)->setTime(7, 0), 'estimated_kcal' => 1900]);
        }
    }

    private function reglages(string $prochain): TrackingSettings
    {
        return TrackingSettings::factory()->for($this->utilisateur)->create(['review_interval_days' => 21, 'next_review_on' => $prochain]);
    }

    public function test_l_ajustement_accepte_cree_un_objectif_une_entree_de_journal_et_fixe_la_suite(): void
    {
        $ancien = $this->objectif();
        $this->suiviStable();

        $this->get('/app/bilan')->assertOk()->assertSee('Accepter 1 750 kcal (actuel : 1 900 kcal)');

        Livewire::test(Bilan::class)
            ->call('cloturer')
            ->assertHasFormErrors(['decision' => 'required'])
            ->fillForm(['decision' => DecisionBilan::Accepter->value, 'commentaire' => 'Moins de fromage.'])
            ->call('cloturer')
            ->assertHasNoFormErrors()
            ->assertNotified('Bilan enregistré')
            ->assertRedirect(JournalEntryResource::getUrl());

        $this->assertSame(1900, $ancien->refresh()->daily_calorie_budget);
        $objectif = Goal::courant();
        $this->assertSame([1750, '2026-12-01', '80.0', 120], [$objectif->daily_calorie_budget, $objectif->effective_from->toDateString(), $objectif->target_weight_kg, $objectif->protein_target_g]);

        $bilan = Review::sole();
        $this->assertSame([$this->utilisateur->id, '0.00', '-0.50', DecisionBilan::Accepter], [$bilan->user_id, $bilan->observed_slope_kg_per_week, $bilan->target_slope_kg_per_week, $bilan->decision]);

        $entree = JournalEntry::sole();
        $this->assertSame([$bilan->id, 7, 7], [$entree->review_id, $entree->weigh_in_count_7d, $entree->meal_count_7d]);
        $this->assertStringContainsString('Budget : 1 900 → 1 750 kcal par jour.', $entree->body);
        $this->assertStringContainsString('Moins de fromage.', $entree->body);

        $this->assertSame('2026-12-22', TrackingSettings::sole()->next_review_on->toDateString());
        $this->assertNull(TrackingSettings::sole()->estimated_maintenance_kcal);

        Livewire::test(Bilan::class)->assertSee('Bilan du jour enregistré')->call('cloturer')->assertNotified('Bilan non enregistré');
        $this->assertSame(1, Review::count());
    }

    public function test_le_bilan_estime_les_proteines_non_notees_et_le_dit(): void
    {
        $this->objectif()->update(['protein_minimum_g' => 100]);
        $this->suiviStable();
        Meal::query()->update(['protein_g' => null, 'description' => 'lentilles vertes cuites 1100g']);

        $this->get('/app/bilan')->assertOk()
            ->assertSee('Protéines : 111 g par jour en moyenne')
            ->assertSee('avec des protéines estimées)');
    }

    public function test_les_objectifs_souples_sont_commentes_et_suivent_le_budget(): void
    {
        $this->objectif()->update(['calorie_target_kcal' => 1800, 'protein_minimum_g' => 100]);
        $this->suiviStable();
        Meal::query()->update(['protein_g' => 110]);

        $this->get('/app/bilan')->assertOk()
            ->assertSee('au-delà des 1 800 kcal visées mais dans le budget de 1 900 kcal.')
            ->assertSee('Protéines : 110 g par jour en moyenne')
            ->assertSee('au-dessus du minimum de 100 g, sous les 120 g visés.');

        Livewire::test(Bilan::class)
            ->fillForm(['decision' => DecisionBilan::Accepter->value])
            ->assertSchemaStateSet(['calories_visees' => 1650])
            ->fillForm(['calories_visees' => 1800])
            ->call('cloturer')
            ->assertHasFormErrors(['calories_visees' => 'max'])
            ->fillForm(['calories_visees' => 1700])
            ->call('cloturer')
            ->assertHasNoFormErrors();

        $objectif = Goal::courant();
        $this->assertSame([1750, 1700, 120, 100], [$objectif->daily_calorie_budget, $objectif->calorie_target_kcal, $objectif->protein_target_g, $objectif->protein_minimum_g]);
        $this->assertStringContainsString('Calories visées : 1 800 → 1 700 kcal par jour.', JournalEntry::sole()->body);
    }

    public function test_les_calories_visees_se_modifient_sans_toucher_au_budget(): void
    {
        $this->objectif()->update(['calorie_target_kcal' => 1800]);
        $this->suiviStable();

        Livewire::test(Bilan::class)
            ->fillForm(['decision' => DecisionBilan::Modifier->value, 'budget' => 1900])
            ->fillForm(['calories_visees' => 1700])
            ->call('cloturer')
            ->assertHasNoFormErrors();

        $this->assertSame([1900, 1700], [Goal::courant()->daily_calorie_budget, Goal::courant()->calorie_target_kcal]);
    }

    public function test_les_calories_visees_ne_passent_pas_sous_le_minimum_conseille(): void
    {
        Profile::factory()->for($this->utilisateur)->create(['sex' => Sex::Homme]);
        $objectif = $this->objectif();
        $visees = function (int $visees, int $budget) use ($objectif): ?int {
            $objectif->update(['calorie_target_kcal' => $visees]);

            return PeriodicReview::utilisateurCourant(21, today())?->viseesPour($budget);
        };

        $this->assertSame(1500, $visees(1600, 1750));
        $this->assertSame(1400, $visees(1400, 1750), 'une valeur choisie plus bas n\'est pas relevée');
        $this->assertSame(1450, $visees(1600, 1450), 'jamais au-dessus du budget');
        $this->assertSame(1700, $visees(1600, 2000));
    }

    public function test_l_ajustement_peut_etre_refuse_ou_modifie(): void
    {
        $this->objectif();
        $this->suiviStable();

        Livewire::test(Bilan::class)->fillForm(['decision' => DecisionBilan::Conserver->value])->call('cloturer')->assertHasNoFormErrors();
        $this->assertSame(1, Goal::count());
        $this->assertSame(DecisionBilan::Conserver, Review::sole()->decision);

        Review::query()->delete();
        Livewire::test(Bilan::class)->fillForm(['decision' => DecisionBilan::Modifier->value, 'budget' => 1820])->call('cloturer')->assertHasNoFormErrors();
        $this->assertSame(1820, Goal::courant()->daily_calorie_budget);
    }

    public function test_la_maintenance_retenue_sert_aux_budgets_proposes_puis_peut_etre_oubliee(): void
    {
        Profile::factory()->for($this->utilisateur)->create(['birthdate' => '1970-05-12', 'sex' => Sex::Homme, 'height_cm' => 178, 'activity_level' => ActivityLevel::Leger]);
        $this->objectif();
        $this->suiviStable();

        Livewire::test(Bilan::class)
            ->fillForm(['decision' => DecisionBilan::Conserver->value, 'adopter_maintenance' => true])
            ->call('cloturer')
            ->assertHasNoFormErrors();

        // poids stable à 1 900 kcal : maintenance 1 900, moins 550 de déficit, relevé au plancher
        $this->assertSame(1900, TrackingSettings::sole()->estimated_maintenance_kcal);
        Livewire::test(Objectifs::class)
            ->assertSee(['Observée sur vos données', '1 500 kcal'])
            ->callAction(TestAction::make('oublierMaintenance')->schemaComponent('proposition'))
            ->assertDontSee('Observée sur vos données');
        $this->assertNull(TrackingSettings::sole()->estimated_maintenance_kcal);
    }

    public function test_sans_objectif_ou_sans_pesees_la_page_dit_quoi_faire(): void
    {
        Livewire::test(Bilan::class)->assertSee('Fixez d\'abord un objectif', false)->call('cloturer')->assertNotified('Bilan non enregistré');

        $this->objectif();
        Livewire::test(Bilan::class)
            ->assertSee('Pas assez de pesées')
            ->call('cloturer')
            ->assertHasNoFormErrors();
        $this->assertNull(Review::sole()->observed_slope_kg_per_week);
    }

    public function test_un_bilan_du_est_signale_sur_le_tableau_de_bord_et_peut_etre_reporte(): void
    {
        $this->objectif();
        $this->reglages('2026-11-29');

        $this->get('/app')->assertOk()->assertSee('Il est temps de faire votre bilan')->assertSee('Prévu depuis 2 jours.');
        $this->assertSame('À faire', Bilan::getNavigationBadge());

        Livewire::test(RappelBilan::class)
            ->call('reporter')
            ->assertNotified('Bilan reporté au 04/12/2026')
            ->assertDontSee('Il est temps de faire votre bilan');

        $this->assertNull(Bilan::getNavigationBadge());
        $this->get('/app')->assertOk()->assertDontSee('Il est temps de faire votre bilan');
    }

    public function test_sans_reglage_le_premier_bilan_vient_un_intervalle_apres_le_premier_objectif(): void
    {
        $this->assertNull(ReviewSchedule::utilisateurCourant()->prochain());
        $this->objectif('2026-11-20');

        $this->assertSame('2026-12-11', ReviewSchedule::utilisateurCourant()->prochain()->toDateString());
        $this->assertFalse(RappelBilan::canView());
    }

    public function test_une_suspension_decale_le_bilan_d_une_semaine_apres_sa_fin(): void
    {
        $this->objectif();
        $this->reglages('2026-11-29');
        $voyage = SuspensionPeriod::factory()->for($this->utilisateur)->create(['starts_on' => '2026-11-27', 'ends_on' => '2026-12-02']);

        $calendrier = ReviewSchedule::utilisateurCourant();
        $this->assertSame('2026-12-09', $calendrier->prochain()->toDateString());
        $this->assertFalse($calendrier->estDu(CarbonImmutable::parse('2026-12-08')));
        $this->assertTrue($calendrier->estDu(CarbonImmutable::parse('2026-12-09')));

        // un bilan déjà en retard au départ n'est pas réclamé pendant le voyage
        TrackingSettings::sole()->update(['next_review_on' => '2026-11-20']);
        $this->assertFalse(RappelBilan::canView());
        $voyage->delete();
        $this->assertTrue(RappelBilan::canView());
    }

    public function test_l_intervalle_se_regle_et_ses_bornes_sont_verifiees(): void
    {
        $this->objectif();

        Livewire::test(Bilan::class)
            ->callAction('regler', data: ['review_interval_days' => 3, 'next_review_on' => '2026-12-10'])
            ->assertHasFormErrors(['review_interval_days']);
        Livewire::test(Bilan::class)
            ->callAction('regler', data: ['review_interval_days' => 14, 'next_review_on' => '2026-12-10'])
            ->assertHasNoFormErrors()
            ->assertNotified('Rappels réglés');

        $this->assertSame([14, '2026-12-10'], [TrackingSettings::sole()->review_interval_days, TrackingSettings::sole()->next_review_on->toDateString()]);
    }

    public function test_les_donnees_d_un_autre_utilisateur_n_entrent_pas_dans_le_bilan(): void
    {
        $autre = User::factory()->create();
        Review::factory()->for($autre)->create(['reviewed_on' => '2026-12-01']);
        TrackingSettings::factory()->for($autre)->create(['next_review_on' => '2026-11-01']);
        $this->objectif('2026-11-20');

        $this->assertNull(Review::dernier());
        $this->assertFalse(RappelBilan::canView());
    }

    /*
     * Scénario: Voir la suspension dans le détail du bilan
     *   Étant donné un voyage d'une semaine déclaré en suspension pendant la période du bilan
     *   Quand j'ouvre le bilan
     *   Alors la semaine du voyage porte la mention « Suspension », et ses repas ne sont pas comptés
     */
    public function test_la_page_signale_les_semaines_de_suspension(): void
    {
        $this->objectif();
        $this->suiviStable();
        $this->get('/app/bilan')->assertOk()->assertDontSee('repas de la suspension non comptés');

        SuspensionPeriod::factory()->for($this->utilisateur)->create(['starts_on' => '2026-11-18', 'ends_on' => '2026-11-24']);

        $this->get('/app/bilan')->assertOk()->assertSeeInOrder(['18/11 – 24/11', 'repas de la suspension non comptés', 'Suspension', '25/11 – 01/12']);
    }

    /*
     * Scénario: Lire la maintenance observée
     *   Étant donné six semaines de suivi complet, et un poids stable à 1 900 kcal par jour
     *   Quand j'ouvre le bilan
     *   Alors la maintenance observée est affichée avec la période sur laquelle elle porte
     */
    public function test_la_page_donne_la_periode_de_la_maintenance_observee(): void
    {
        $this->objectif();
        $this->suiviStable();

        $this->get('/app/bilan')->assertOk()
            ->assertSee('du 20/10 au 01/12')
            ->assertSee('Retenir 1 900 kcal comme maintenance estimée');
    }

    /*
     * Scénario: Ouvrir le bilan après un mois de suivi seulement
     *   Étant donné trente jours de suivi complet
     *   Quand j'ouvre le bilan
     *   Alors il explique pourquoi la maintenance observée n'est pas encore connue
     *   Et il ne propose pas de la retenir
     */
    public function test_la_page_dit_pourquoi_la_maintenance_observee_manque(): void
    {
        $this->objectif();
        $this->suiviStable(30);

        $this->get('/app/bilan')->assertOk()
            ->assertSee('au moins 35 jours de suivi')
            ->assertDontSee('comme maintenance estimée');
    }

    /*
     * Scénario: Lire la pente d'un bilan refait trop tôt
     *   Étant donné six semaines de suivi à poids stable et un bilan fait il y a quatre jours
     *   Quand j'ouvre le bilan
     *   Alors la pente des 42 derniers jours est affichée à titre indicatif, avec l'avis qu'il est trop tôt pour conclure
     *   Quand j'enregistre ce bilan
     *   Alors aucune pente n'y est consignée
     */
    public function test_un_bilan_trop_recent_affiche_une_pente_indicative_sans_l_enregistrer(): void
    {
        $this->objectif();
        $this->suiviStable();
        $precedent = Review::factory()->for($this->utilisateur)->create(['reviewed_on' => '2026-11-27']);

        $this->get('/app/bilan')->assertOk()
            ->assertSeeInOrder(['Pente réelle', '0,00 kg/sem.', 'sur 42 jours, à titre indicatif', 'trop tôt pour juger votre pente']);

        Livewire::test(Bilan::class)->call('cloturer')->assertHasNoFormErrors();
        $this->assertNull(Review::query()->whereKeyNot($precedent->id)->sole()->observed_slope_kg_per_week);
    }
}
