<?php

namespace Tests\Feature;

use App\Enums\ActivityLevel;
use App\Enums\Sex;
use App\Filament\App\Pages\Objectifs;
use App\Models\Goal;
use App\Models\Profile;
use App\Models\User;
use App\Models\WeighIn;
use App\Services\DailyBalance;
use Filament\Actions\Testing\TestAction;
use Filament\Tables\Columns\Column;
use Illuminate\Support\Carbon;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Objectifs : budget proposé et détail (FR-6, FR-7), saisie (FR-8),
 * historisation et suppression (FR-9), date cible indicative (FR-10), isolation (FR-5).
 *
 * @feature Objectifs
 */
class ObjectifsTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-11-27 08:00');
    }

    private function utilisateurAvecProfil(): User
    {
        $utilisateur = User::factory()->create();
        Profile::factory()->for($utilisateur)->create([
            'birthdate' => '1970-05-12', 'sex' => Sex::Homme, 'height_cm' => 178,
            'activity_level' => ActivityLevel::Leger, 'start_weight_kg' => 95.0,
        ]);
        WeighIn::factory()->for($utilisateur)->create(['measured_on' => '2026-11-26', 'weight_kg' => 92.4]);

        return $utilisateur;
    }

    public function test_la_page_propose_un_budget_detaille_calcule_sur_la_derniere_pesee(): void
    {
        $this->actingAs($this->utilisateurAvecProfil());

        $this->get('/app/objectifs')->assertOk()->assertSee('Estimation de départ');

        // 92,4 kg, 178 cm, 56 ans, homme, léger, 0,5 kg/sem. (voir CalorieBudgetTest)
        Livewire::test(Objectifs::class)
            ->assertSchemaStateSet(['target_rate_kg_per_week' => 0.5, 'daily_calorie_budget' => 1870])
            ->assertSee(['1 762 kcal', '2 422 kcal', '− 550 kcal', '1 870 kcal']);
    }

    /*
     * Scénario: Le budget calculé suit le rythme visé
     *   Étant donné un profil complet et une pesée
     *   Quand je change le rythme visé
     *   Alors le déficit et le budget calculé changent
     *   Et je peux reporter ce budget dans mes valeurs quotidiennes
     */
    public function test_le_budget_propose_suit_le_rythme_saisi_et_peut_etre_repris(): void
    {
        $this->actingAs($this->utilisateurAvecProfil());

        Livewire::test(Objectifs::class)
            ->fillForm(['target_rate_kg_per_week' => 0.25, 'daily_calorie_budget' => 1500])
            ->assertSee('− 275 kcal')
            ->callAction(TestAction::make('utiliserBudgetPropose')->schemaComponent('objectif'))
            ->assertSchemaStateSet(['daily_calorie_budget' => 2150]);
    }

    public function test_enregistrer_un_objectif_le_conserve_avec_une_date_cible_indicative(): void
    {
        $utilisateur = $this->utilisateurAvecProfil();
        $this->actingAs($utilisateur);

        Livewire::test(Objectifs::class)
            ->fillForm(['target_weight_kg' => 80, 'target_rate_kg_per_week' => 0.5, 'daily_calorie_budget' => 1900, 'protein_target_g' => 120])
            ->call('enregistrer')
            ->assertHasNoFormErrors()
            ->assertNotified('Objectif enregistré');

        $objectif = Goal::sole();
        $this->assertSame($utilisateur->id, $objectif->user_id);
        $this->assertSame(1900, $objectif->daily_calorie_budget);
        $this->assertSame('2026-11-27', $objectif->effective_from->toDateString());
        // 12,4 kg à 0,5 kg/semaine → 174 jours
        $this->assertSame('2027-05-20', $objectif->indicative_target_date?->toDateString());
    }

    public function test_les_objectifs_souples_sont_ceux_que_l_utilisateur_fixe(): void
    {
        $this->actingAs($this->utilisateurAvecProfil());

        // rien n'est proposé d'office
        Livewire::test(Objectifs::class)
            ->assertSchemaStateSet(['calorie_target_kcal' => null, 'protein_target_g' => null, 'protein_minimum_g' => null])
            ->fillForm(['target_weight_kg' => 80, 'daily_calorie_budget' => 2100, 'calorie_target_kcal' => 2200, 'protein_target_g' => 120, 'protein_minimum_g' => 130])
            ->call('enregistrer')
            ->assertHasFormErrors(['calorie_target_kcal', 'protein_minimum_g'])
            ->assertSee('Les calories visées ne peuvent pas dépasser le budget quotidien.')
            ->fillForm(['calorie_target_kcal' => 1900, 'protein_minimum_g' => 100])
            ->call('enregistrer')
            ->assertHasNoFormErrors();

        $objectif = Goal::sole();
        $this->assertSame([2100, 1900, 120, 100], [$objectif->daily_calorie_budget, $objectif->calorie_target_kcal, $objectif->protein_target_g, $objectif->protein_minimum_g]);
    }

    public function test_un_minimum_de_proteines_se_fixe_sans_cible(): void
    {
        $this->actingAs($this->utilisateurAvecProfil());

        Livewire::test(Objectifs::class)
            ->fillForm(['target_weight_kg' => 80, 'protein_minimum_g' => 90])
            ->call('enregistrer')
            ->assertHasNoFormErrors();

        $this->assertSame([null, 90], [Goal::sole()->protein_target_g, Goal::sole()->protein_minimum_g]);
    }

    public function test_un_changement_d_objectif_cree_une_nouvelle_ligne_et_garde_l_ancienne(): void
    {
        $utilisateur = $this->utilisateurAvecProfil();
        $this->actingAs($utilisateur);
        $ancien = Goal::factory()->for($utilisateur)->create(['effective_from' => '2026-10-01', 'daily_calorie_budget' => 2000, 'target_weight_kg' => 82]);

        Livewire::test(Objectifs::class)
            ->assertSchemaStateSet(['daily_calorie_budget' => 2000])
            ->fillForm(['target_weight_kg' => 80, 'daily_calorie_budget' => 1850])
            ->call('enregistrer')
            ->assertHasNoFormErrors();

        $this->assertSame(2, Goal::count());
        $this->assertSame(2000, $ancien->refresh()->daily_calorie_budget);
        $this->assertSame(1850, Goal::courant()?->daily_calorie_budget);

        Livewire::test(Objectifs::class)
            ->assertCanSeeTableRecords(Goal::all())
            ->assertSchemaStateSet(['daily_calorie_budget' => 1850]);
    }

    /*
     * Scénario: Sans rythme visé, aucun budget n'est calculé
     *   Étant donné un profil complet et une pesée
     *   Quand je vide le rythme visé
     *   Alors la page me demande un rythme, au lieu de calculer comme pour un maintien du poids
     */
    public function test_sans_rythme_vise_aucun_budget_n_est_calcule(): void
    {
        $this->actingAs($this->utilisateurAvecProfil());

        Livewire::test(Objectifs::class)
            ->fillForm(['target_rate_kg_per_week' => ''])
            ->assertSee('Indiquez votre rythme visé pour calculer un budget')
            ->assertDontSee('2 422 kcal')
            ->assertActionDisabled(TestAction::make('utiliserBudgetPropose')->schemaComponent('objectif'));
    }

    /*
     * Scénario: Supprimer l'objectif en vigueur rétablit le précédent
     *   Étant donné deux objectifs, et des jours passés comparés à chacun
     *   Quand je supprime le plus récent
     *   Alors on m'annonce d'abord que le précédent reprendra
     *   Et le précédent est en vigueur, et le formulaire le reprend
     */
    public function test_supprimer_l_objectif_en_vigueur_retablit_le_precedent(): void
    {
        $utilisateur = $this->utilisateurAvecProfil();
        $this->actingAs($utilisateur);
        $ancien = Goal::factory()->for($utilisateur)->create(['effective_from' => '2026-10-01', 'daily_calorie_budget' => 2000]);
        $errone = Goal::factory()->for($utilisateur)->create(['effective_from' => '2026-11-20', 'daily_calorie_budget' => 1550]);

        Livewire::test(Objectifs::class)
            ->assertSchemaStateSet(['daily_calorie_budget' => 1550])
            ->mountAction(TestAction::make('delete')->table($errone))
            ->assertMountedActionModalSee(['celui du 01/10/2026', 'reprendra'])
            ->callMountedAction()
            ->assertNotified('Objectif supprimé')
            ->assertCanNotSeeTableRecords([$errone])
            ->assertSchemaStateSet(['daily_calorie_budget' => 2000]);

        $this->assertTrue(Goal::courant()?->is($ancien));
        $this->assertSame(2000, DailyBalance::utilisateurCourant()->budgetDuJour(Carbon::parse('2026-11-21')));
    }

    /*
     * Scénario: Supprimer un ancien objectif ne touche pas à ma saisie
     *   Étant donné deux objectifs et un nouveau budget en cours de saisie
     *   Quand je supprime l'ancien
     *   Alors on me dit que l'objectif en vigueur ne change pas
     *   Et ma saisie est gardée
     */
    public function test_supprimer_un_ancien_objectif_garde_la_saisie(): void
    {
        $utilisateur = $this->utilisateurAvecProfil();
        $this->actingAs($utilisateur);
        $ancien = Goal::factory()->for($utilisateur)->create(['effective_from' => '2026-10-01']);
        $courant = Goal::factory()->for($utilisateur)->create(['effective_from' => '2026-11-20']);

        Livewire::test(Objectifs::class)
            ->fillForm(['daily_calorie_budget' => 1777])
            ->mountAction(TestAction::make('delete')->table($ancien))
            ->assertMountedActionModalSee('Votre objectif en vigueur ne change pas.')
            ->callMountedAction()
            ->assertSchemaStateSet(['daily_calorie_budget' => 1777]);

        $this->assertSame([$courant->id], Goal::query()->pluck('id')->all());
    }

    /*
     * Scénario: Supprimer son seul objectif
     *   Étant donné un seul objectif
     *   Quand je le supprime
     *   Alors on m'annonce qu'il n'y aura plus de budget
     *   Et le tableau de bord s'affiche sans objectif
     */
    public function test_supprimer_son_seul_objectif_est_possible(): void
    {
        $utilisateur = $this->utilisateurAvecProfil();
        $this->actingAs($utilisateur);
        $seul = Goal::factory()->for($utilisateur)->create(['effective_from' => '2026-10-01']);

        Livewire::test(Objectifs::class)
            ->mountAction(TestAction::make('delete')->table($seul))
            ->assertMountedActionModalSee('votre seul objectif')
            ->callMountedAction()
            ->assertSee('Aucun objectif enregistré');

        $this->assertNull(Goal::courant());
        $this->get('/app')->assertOk();
    }

    /*
     * Scénario: Un profil incomplet est signalé
     *   Étant donné un profil sans sexe ni niveau d'activité
     *   Alors la page dit quoi compléter, et aucun budget calculé ne peut être repris
     */
    public function test_un_profil_incomplet_est_signale_au_lieu_du_budget(): void
    {
        $utilisateur = User::factory()->create();
        Profile::factory()->for($utilisateur)->create(['sex' => null, 'activity_level' => null]);
        WeighIn::factory()->for($utilisateur)->create(['weight_kg' => 80]);
        $this->actingAs($utilisateur);

        Livewire::test(Objectifs::class)
            ->assertSee('renseignez dans « Mon profil » votre sexe, niveau d&#039;activité physique', escape: false)
            ->assertSchemaStateSet(['daily_calorie_budget' => null])
            ->assertActionDisabled(TestAction::make('utiliserBudgetPropose')->schemaComponent('objectif'));
    }

    public function test_sans_aucun_poids_connu_la_page_demande_une_pesee(): void
    {
        $this->actingAs(User::factory()->create());

        Livewire::test(Objectifs::class)->assertSee('saisissez une pesée dans « Pesées »');
    }

    public function test_des_valeurs_manquantes_ou_hors_bornes_sont_refusees(): void
    {
        $this->actingAs($this->utilisateurAvecProfil());

        Livewire::test(Objectifs::class)
            ->fillForm(['target_weight_kg' => null, 'target_rate_kg_per_week' => 3, 'daily_calorie_budget' => 300])
            ->call('enregistrer')
            ->assertHasFormErrors([
                'target_weight_kg' => ['Indiquez votre poids cible, en kg.'],
                'target_rate_kg_per_week' => ['Un rythme de plus de 1,5 kg par semaine n\'est pas raisonnable sans suivi médical.'],
                'daily_calorie_budget' => 'min',
            ]);

        $this->assertSame(0, Goal::count());
    }

    public function test_les_objectifs_d_un_autre_utilisateur_n_apparaissent_jamais(): void
    {
        $moi = $this->utilisateurAvecProfil();
        $autre = User::factory()->admin()->create();
        $mien = Goal::factory()->for($moi)->create();

        $this->actingAs($autre);
        Livewire::test(Objectifs::class)->assertCanNotSeeTableRecords([$mien]);
        $this->assertNull(Goal::courant());
    }

    /**
     * FR-33 : sur smartphone, l'historique se limite à la date, au poids cible et au budget.
     */
    public function test_les_colonnes_secondaires_de_l_historique_sont_masquees_sur_petit_ecran(): void
    {
        $this->actingAs($this->utilisateurAvecProfil());
        $composant = Livewire::test(Objectifs::class);

        foreach (['effective_from', 'target_weight_kg', 'daily_calorie_budget'] as $colonne) {
            $composant->assertTableColumnExists($colonne, fn (Column $c): bool => $c->getVisibleFrom() === null);
        }

        foreach (['target_rate_kg_per_week', 'protein_target_g', 'indicative_target_date'] as $colonne) {
            $composant->assertTableColumnExists($colonne, fn (Column $c): bool => $c->getVisibleFrom() === 'md');
        }
    }
}
