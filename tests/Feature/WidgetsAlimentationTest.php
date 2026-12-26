<?php

namespace Tests\Feature;

use App\Enums\ActivityLevel;
use App\Enums\FamilleMoment;
use App\Enums\Sex;
use App\Filament\App\Pages\Contextes;
use App\Filament\App\Resources\Meals\Pages\ListMeals;
use App\Filament\App\Widgets\BudgetDuJour;
use App\Filament\App\Widgets\BudgetHebdomadaire;
use App\Filament\App\Widgets\CaloriesDeLaSemaine;
use App\Filament\App\Widgets\CaloriesParJour;
use App\Models\Goal;
use App\Models\Meal;
use App\Models\Profile;
use App\Models\User;
use App\Models\WeighIn;
use Filament\Widgets\ChartWidget;
use Illuminate\Support\Carbon;
use Laraskel\Charts\Palette;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Calories par jour (FR-30), budget du jour et de la semaine (FR-17, FR-31),
 * vue par contexte (FR-50), alimentés des seules données de l'utilisateur (FR-5).
 */
class WidgetsAlimentationTest extends TestCase
{
    private User $utilisateur;

    protected function setUp(): void
    {
        parent::setUp();
        // jeudi : semaine du lundi 30/11 au dimanche 06/12
        Carbon::setTestNow('2026-12-03 20:00');

        $this->utilisateur = User::factory()->create();
        Profile::factory()->for($this->utilisateur)->create([
            'birthdate' => '1976-06-01', 'sex' => Sex::Homme, 'height_cm' => 180, 'activity_level' => ActivityLevel::Sedentaire,
        ]);
        Goal::factory()->for($this->utilisateur)->create(['effective_from' => '2026-11-01', 'daily_calorie_budget' => 1800, 'target_rate_kg_per_week' => 0.5]);
        WeighIn::factory()->for($this->utilisateur)->create(['measured_on' => '2026-12-03', 'weight_kg' => 85]);

        foreach (['2026-11-30 12:00' => 1700, '2026-12-01 12:00' => 2000, '2026-12-03 12:00' => 2600] as $instant => $kcal) {
            Meal::factory()->for($this->utilisateur)->create(['eaten_at' => $instant, 'estimated_kcal' => $kcal]);
        }

        Meal::factory()->for(User::factory()->create())->create(['eaten_at' => '2026-12-02 12:00', 'estimated_kcal' => 4000, 'context_tag' => 'secret']);
        $this->actingAs($this->utilisateur);
    }

    /**
     * @return array{labels: list<string>, datasets: list<array<string, mixed>>}
     */
    private function donnees(ChartWidget $graphique): array
    {
        return (fn () => $this->getCachedData())->call($graphique);
    }

    public function test_les_calories_par_jour_portent_couleurs_budget_et_maintenance_de_l_utilisateur_seul(): void
    {
        $donnees = $this->donnees(Livewire::test(CaloriesParJour::class)->set('filter', '4s')->instance());

        $this->assertSame(['30/11', '01/12', '02/12', '03/12'], $donnees['labels']);
        $this->assertSame([1700, 2000, null, 2600], $donnees['datasets'][0]['data']);
        $this->assertSame(['Calories', 'Budget', 'Maintenance'], array_column($donnees['datasets'], 'label'));
        $this->assertSame(1800, $donnees['datasets'][1]['data'][0]);
        $this->assertSame('line', $donnees['datasets'][1]['type']);

        // maintenance (Mifflin-St Jeor, homme de 50 ans, 85 kg, 180 cm) : 1 730 × 1,2 (sédentaire)
        $this->assertSame(2076, $donnees['datasets'][2]['data'][0]);
        $this->assertSame(CaloriesParJour::COULEUR_BUDGET, $donnees['datasets'][0]['backgroundColor'][0]);
        $this->assertSame(CaloriesParJour::COULEUR_MAINTENANCE, $donnees['datasets'][0]['backgroundColor'][3]);
        $this->assertNotContains($donnees['datasets'][0]['backgroundColor'][1], [CaloriesParJour::COULEUR_BUDGET, CaloriesParJour::COULEUR_MAINTENANCE]);
    }

    public function test_la_couleur_va_du_vert_au_vermillon_entre_budget_et_maintenance(): void
    {
        $this->assertSame(CaloriesParJour::COULEUR_BUDGET, CaloriesParJour::couleur(1800, 1800, 2200));
        $this->assertSame('#6B7E3A', CaloriesParJour::couleur(2000, 1800, 2200));
        $this->assertSame(CaloriesParJour::COULEUR_MAINTENANCE, CaloriesParJour::couleur(2200, 1800, 2200));
        $this->assertSame(CaloriesParJour::COULEUR_MAINTENANCE, CaloriesParJour::couleur(1900, 1800, null));
        $this->assertSame(Palette::NEUTRE, CaloriesParJour::couleur(1900, null, 2200));
    }

    public function test_sans_repas_le_graphique_invite_a_en_saisir(): void
    {
        $this->actingAs(User::factory()->create());

        Livewire::test(CaloriesParJour::class)->assertSee('Enregistrez vos repas dans « Repas »');
    }

    public function test_le_budget_du_jour_et_de_la_semaine_est_affiche(): void
    {
        Livewire::test(BudgetHebdomadaire::class)
            ->assertSee('Dépassé de 800 kcal')
            ->assertSee('2 600 kcal consommées sur 1 800')
            ->assertSee('6 300 kcal sur 12 600 depuis lundi 30/11')
            ->assertSee('6 300 kcal')
            ->assertSee('-900 kcal')
            ->assertSee('Budget cumulé sur 4 jour(s) : 7 200 kcal');
    }

    public function test_sans_objectif_le_budget_invite_a_en_fixer_un(): void
    {
        $this->actingAs(User::factory()->create());

        Livewire::test(BudgetHebdomadaire::class)->assertSee('Fixez un objectif dans « Objectifs »');
    }

    public function test_la_vue_contexte_compare_les_contextes_de_l_utilisateur_seul(): void
    {
        Meal::factory()->for($this->utilisateur)->create(['eaten_at' => '2026-11-28 20:00', 'estimated_kcal' => 2500, 'context_tag' => 'repas amis']);

        $this->get('/app/contextes')->assertOk()->assertSee('Repas par contexte');

        Livewire::test(Contextes::class)
            ->assertSee('repas amis')
            ->assertSee('Sans contexte')
            ->assertSee('+400 kcal')
            ->assertDontSee('secret');
    }

    public function test_l_anneau_du_jour_montre_le_reste_ou_le_depassement(): void
    {
        Livewire::test(BudgetDuJour::class)->assertSeeInOrder(['Dépassé de', '800', '2 600 kcal consommées sur 1 800']);

        Meal::query()->whereDate('eaten_at', '2026-12-03')->update(['estimated_kcal' => 600]);

        Livewire::test(BudgetDuJour::class)
            ->assertSeeInOrder(['Il reste', '1 200', '600 kcal consommées sur 1 800'])
            ->assertSeeHtml('stroke-dasharray="33 100"');
    }

    public function test_sans_objectif_l_anneau_invite_a_en_fixer_un(): void
    {
        $this->actingAs(User::factory()->create());

        Livewire::test(BudgetDuJour::class)->assertSee('Fixez un objectif');
        Livewire::test(CaloriesDeLaSemaine::class)->assertSee('Aucun repas noté depuis lundi.');
    }

    public function test_les_calories_de_la_semaine_sont_reparties_par_moment_pour_l_utilisateur_seul(): void
    {
        Meal::query()->update(['moment' => 'Déjeuner']);
        // dimanche précédent : hors de la semaine
        Meal::factory()->for($this->utilisateur)->create(['eaten_at' => '2026-11-29 12:00', 'estimated_kcal' => 999, 'moment' => 'Dîner']);
        Meal::factory()->for($this->utilisateur)->create(['eaten_at' => '2026-12-03 08:00', 'estimated_kcal' => 300, 'moment' => 'Petit-déjeuner']);

        $widget = Livewire::test(CaloriesDeLaSemaine::class)
            ->assertSee('Petit-déjeuner : 300 kcal')
            ->assertSee('2 900 kcal')
            ->assertDontSee('Dîner')
            ->instance();
        $this->assertInstanceOf(CaloriesDeLaSemaine::class, $widget);
        $jours = $widget->jours();

        $this->assertSame([1700, 2000, 0, 2900], array_column($jours, 'total'));
        $this->assertSame(['teinte-4' => 300, 'teinte-3' => 2600, 'teinte-2' => 0, 'teinte-1' => 0, 'neutre' => 0], $jours[3]['parts']);
    }

    public function test_un_moment_libre_trouve_sa_famille(): void
    {
        $attendus = [
            'Petit-déjeuner' => FamilleMoment::PetitDejeuner, 'Déjeuner' => FamilleMoment::Dejeuner, 'DINER' => FamilleMoment::Diner,
            'Goûter' => FamilleMoment::EnCas, 'Collation' => FamilleMoment::EnCas, 'Apéro' => FamilleMoment::EnCas, 'Dessert' => FamilleMoment::EnCas,
            'dessert-déjeuner' => FamilleMoment::EnCas, 'collation 17h00' => FamilleMoment::EnCas, 'Dîner' => FamilleMoment::Diner,
            'ravitaillement' => FamilleMoment::Autre,
        ];

        foreach ($attendus as $moment => $famille) {
            $this->assertSame($famille, FamilleMoment::duMoment($moment), $moment);
        }
    }

    public function test_la_carte_d_un_repas_porte_la_couleur_du_moment_et_sa_part_du_budget(): void
    {
        Meal::query()->whereDate('eaten_at', '2026-12-01')->update(['estimated_kcal' => 450, 'moment' => 'Goûter']);

        Livewire::test(ListMeals::class)
            ->assertSee('12:00 Goûter')
            ->assertSeeHtml('miam-carte miam-teinte-2')
            ->assertSee('25 % du budget du jour');
    }
}
