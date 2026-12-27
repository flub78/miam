<?php

namespace Tests\Feature;

use App\Filament\App\Widgets\CaloriesParJour;
use App\Filament\App\Widgets\CourbeImc;
use App\Filament\App\Widgets\CourbeMasseGrasse;
use App\Filament\App\Widgets\CourbePoids;
use App\Filament\App\Widgets\CourbeTourDeTaille;
use App\Filament\App\Widgets\JaugeImc;
use App\Models\BodyMeasurement;
use App\Models\Goal;
use App\Models\Meal;
use App\Models\MealItem;
use App\Models\Profile;
use App\Models\SuspensionPeriod;
use App\Models\User;
use App\Models\WeighIn;
use App\Services\DailyBalance;
use App\Services\WeightTrend;
use Database\Seeders\DonneesDemoSeeder;
use Illuminate\Support\Carbon;
use Laraskel\Core\Demo\CatalogueDemo;
use Laraskel\Users\Database\Seeders\DemoSeeder;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Données de démonstration de Miam : `laraskel:demo` remplit le compte utilisateur
 * de démonstration de trois mois de suivi, sans toucher aux autres comptes.
 */
class DonneesDemoTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-12-06 18:00');
        config(['laraskel.demo.actif' => true]);
    }

    public function test_le_seeder_de_miam_est_inscrit_apres_celui_qui_cree_les_comptes(): void
    {
        $seeders = app(CatalogueDemo::class)->seeders();

        $this->assertContains(DonneesDemoSeeder::class, $seeders);
        $this->assertGreaterThan(array_search(DemoSeeder::class, $seeders, true), array_search(DonneesDemoSeeder::class, $seeders, true));
    }

    public function test_laraskel_demo_remplit_le_compte_utilisateur_de_demonstration(): void
    {
        $this->artisan('laraskel:demo')->assertSuccessful();

        $utilisateur = User::query()->where('email', DonneesDemoSeeder::EMAIL)->firstOrFail();
        $this->actingAs($utilisateur);

        $this->assertSame(1, Profile::query()->count());
        $this->assertSame(2, Goal::query()->count());
        $this->assertSame(1, SuspensionPeriod::query()->count());
        $this->assertGreaterThanOrEqual(70, WeighIn::query()->count());
        $this->assertTrue(WeighIn::query()->whereDate('measured_on', '2026-12-06')->exists());
        $this->assertSame('2026-09-08', WeighIn::query()->orderBy('measured_on')->firstOrFail()->measured_on->toDateString());

        $tendance = WeightTrend::utilisateurCourant();
        $this->assertLessThan(-0.2, $tendance->pente(Carbon::today()->subDays(20)->toImmutable(), Carbon::today()->toImmutable()));

        $bilan = DailyBalance::utilisateurCourant();
        $this->assertNotNull($bilan->budgetDuJour(Carbon::today()));
        $this->assertGreaterThan(1200, $bilan->caloriesDuJour(Carbon::yesterday()));
        $this->assertEquals('2026-10-08', $bilan->premierJour()?->toDateString());
        $this->assertSame(0, Meal::query()->whereDoesntHave('items')->count());
        $this->assertSame(
            (int) MealItem::query()->sum('kcal'),
            (int) Meal::query()->sum('estimated_kcal'),
        );
        $this->assertContains('vacances', Meal::contextesConnus());
    }

    public function test_les_graphiques_du_compte_de_demonstration_ne_sont_pas_vides(): void
    {
        $this->artisan('laraskel:demo')->assertSuccessful();
        $this->actingAs(User::query()->where('email', DonneesDemoSeeder::EMAIL)->firstOrFail());

        foreach ([CourbePoids::class, JaugeImc::class, CourbeImc::class, CourbeTourDeTaille::class, CourbeMasseGrasse::class, CaloriesParJour::class] as $widget) {
            Livewire::test($widget)->assertDontSee('Saisissez votre première pesée')->assertDontSee('Enregistrez vos repas')->assertDontSee('Saisissez votre tour de taille');
        }
    }

    public function test_relancer_la_demo_recree_les_donnees_sans_doublon_ni_toucher_aux_autres_comptes(): void
    {
        $autre = User::factory()->create();
        WeighIn::factory()->for($autre)->create(['measured_on' => '2026-12-01', 'weight_kg' => 70]);
        Meal::factory()->for($autre)->create();

        $this->artisan('laraskel:demo')->assertSuccessful();
        $comptes = $this->comptesDuCompteDemo();

        $this->artisan('laraskel:demo')->assertSuccessful();

        $this->assertSame($comptes, $this->comptesDuCompteDemo());
        $this->assertSame(1, WeighIn::query()->where('user_id', $autre->id)->count());
        $this->assertSame(1, Meal::query()->where('user_id', $autre->id)->count());
    }

    /**
     * @return array<string, int>
     */
    private function comptesDuCompteDemo(): array
    {
        $id = User::query()->where('email', DonneesDemoSeeder::EMAIL)->value('id');

        return [
            'pesees' => WeighIn::query()->where('user_id', $id)->count(),
            'mensurations' => BodyMeasurement::query()->where('user_id', $id)->count(),
            'repas' => Meal::query()->where('user_id', $id)->count(),
            'lignes' => MealItem::query()->whereIn('meal_id', Meal::query()->where('user_id', $id)->select('id'))->count(),
            'objectifs' => Goal::query()->where('user_id', $id)->count(),
            'profils' => Profile::query()->where('user_id', $id)->count(),
        ];
    }
}
