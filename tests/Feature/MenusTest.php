<?php

namespace Tests\Feature;

use App\Assistant\PropositionMenu;
use App\Filament\App\Resources\Meals\MealResource;
use App\Filament\App\Resources\Meals\Pages\CreateMeal;
use App\Filament\App\Resources\WeeklyMenus\Pages\CreateWeeklyMenu;
use App\Filament\App\Resources\WeeklyMenus\Pages\EditWeeklyMenu;
use App\Filament\App\Resources\WeeklyMenus\RelationManagers\MenuItemsRelationManager;
use App\Models\Goal;
use App\Models\Meal;
use App\Models\MenuItem;
use App\Models\User;
use App\Models\WeeklyMenu;
use Filament\Actions\Testing\TestAction;
use Illuminate\Support\Carbon;
use Laraskel\Llm\EchecLlm;
use Laraskel\Llm\Models\EchangeLlm;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Prism\Prism\Facades\Prism;
use Prism\Prism\Testing\PrismFake;
use Prism\Prism\Testing\StructuredResponseFake;
use Prism\Prism\ValueObjects\Usage;
use Tests\TestCase;

/**
 * Menus de la semaine (FR-52 à FR-55) ; assistant simulé par `Prism::fake()`.
 */
class MenusTest extends TestCase
{
    private User $utilisateur;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-12-03 13:00'); // un jeudi
        config(['laraskel-llm.fournisseur' => 'anthropic', 'laraskel-llm.modele' => 'modele-de-test']);
        $this->utilisateur = User::factory()->create();
        Goal::factory()->for($this->utilisateur)->create(['effective_from' => '2026-11-01', 'daily_calorie_budget' => 1900]);
        $this->actingAs($this->utilisateur);
    }

    private function menu(): WeeklyMenu
    {
        return WeeklyMenu::factory()->for($this->utilisateur)->create(['week_start' => '2026-12-07']);
    }

    private function repasDuMenu(WeeklyMenu $menu): Testable
    {
        return Livewire::test(MenuItemsRelationManager::class, ['ownerRecord' => $menu, 'pageClass' => EditWeeklyMenu::class]);
    }

    /**
     * @param  array<string, mixed>  $donnees
     */
    private function simulerLeModele(array $donnees): PrismFake
    {
        return Prism::fake([StructuredResponseFake::make()->withStructured($donnees)->withUsage(new Usage(900, 400))]);
    }

    /**
     * @return array<string, mixed>
     */
    private static function repasPropose(int $jour, int $kcal = 400): array
    {
        return ['jour' => $jour, 'moment' => 'Dîner', 'description' => 'Soupe', 'kcal' => $kcal, 'libre' => false];
    }

    public function test_un_menu_couvre_la_semaine_du_lundi_et_une_semaine_n_a_qu_un_menu(): void
    {
        Livewire::test(CreateWeeklyMenu::class)
            ->fillForm(['week_start' => '2026-12-10', 'note' => 'Invités samedi'])
            ->call('create')
            ->assertHasNoFormErrors();

        $menu = WeeklyMenu::query()->sole();
        $this->assertSame('2026-12-07', $menu->week_start->toDateString());
        $this->assertSame('Semaine du 7 décembre 2026', $menu->libelle());

        Livewire::test(CreateWeeklyMenu::class)
            ->fillForm(['week_start' => '2026-12-13'])
            ->call('create')
            ->assertHasFormErrors(['week_start']);
        $this->assertSame(1, WeeklyMenu::query()->count());
    }

    public function test_on_compose_le_menu_avec_un_seul_repas_libre_non_quantifie(): void
    {
        $menu = $this->menu();

        $this->repasDuMenu($menu)
            ->callAction(TestAction::make('create')->table(), ['day' => 1, 'moment' => 'Dîner', 'description' => 'Soupe de potiron, pain 40 g', 'indicative_kcal' => 450])
            ->assertHasNoFormErrors()
            ->callAction(TestAction::make('create')->table(), ['day' => 6, 'moment' => 'Dîner', 'description' => 'Repas libre', 'is_free_meal' => true, 'indicative_kcal' => 900])
            ->assertHasNoFormErrors()
            ->callAction(TestAction::make('create')->table(), ['day' => 7, 'moment' => 'Déjeuner', 'description' => 'Restaurant', 'is_free_meal' => true])
            ->assertHasFormErrors(['is_free_meal'])
            ->assertSee('Repas libre');

        $this->assertSame([[1, 450, false], [6, null, true]], $menu->items()->get()->map(fn (MenuItem $repas) => [$repas->day, $repas->indicative_kcal, $repas->is_free_meal])->all());
    }

    public function test_la_moyenne_indicative_indique_le_nombre_de_jours_chiffres(): void
    {
        $menu = $this->menu();
        MenuItem::factory()->for($menu)->create(['day' => 1, 'indicative_kcal' => 500]);
        MenuItem::factory()->for($menu)->create(['day' => 1, 'indicative_kcal' => 1300]);
        MenuItem::factory()->for($menu)->create(['day' => 2, 'indicative_kcal' => 600]);
        MenuItem::factory()->for($menu)->libre()->create(['day' => 6]);

        $this->get('/app/menus')->assertOk()->assertSee("1\u{202F}200 kcal/j sur 2 j");
    }

    public function test_l_assistant_propose_un_menu_qui_remplace_le_precedent(): void
    {
        $menu = $this->menu();
        MenuItem::factory()->for($menu)->create(['description' => 'Ancien repas']);
        $modele = $this->simulerLeModele(['repas' => [
            ['jour' => 1, 'moment' => 'Déjeuner', 'description' => 'Poulet 150 g, riz cuit 200 g, poireaux', 'kcal' => 620, 'libre' => false],
            ['jour' => 9, 'moment' => 'Dîner', 'description' => 'Jour invalide', 'kcal' => 500, 'libre' => false],
            ['jour' => 6, 'moment' => 'Dîner', 'description' => 'Repas libre', 'kcal' => 0, 'libre' => true],
            ['jour' => 7, 'moment' => 'Déjeuner', 'description' => 'Rôti de porc, pommes de terre', 'kcal' => 700, 'libre' => true],
            ['jour' => 2, 'moment' => '', 'description' => '  ', 'kcal' => 300, 'libre' => false],
            ...array_map(self::repasPropose(...), [2, 3, 4, 5]),
        ]]);

        $this->repasDuMenu($menu)
            ->callAction(TestAction::make('proposer')->table(), ['avec_repas_libre' => true, 'consignes' => 'poisson deux fois'])
            ->assertNotified('Menu proposé, à ajuster'); // journées très en dessous du budget

        $this->assertSame(
            [[1, 'Poulet 150 g, riz cuit 200 g, poireaux', 620, false], [2, 'Soupe', 400, false], [3, 'Soupe', 400, false], [4, 'Soupe', 400, false], [5, 'Soupe', 400, false], [6, 'Repas libre', null, true], [7, 'Rôti de porc, pommes de terre', 700, false]],
            $menu->items()->get()->map(fn (MenuItem $repas) => [$repas->day, $repas->description, $repas->indicative_kcal, $repas->is_free_meal])->all(),
        );
        $modele->assertRequest(function (array $requetes): void {
            $this->assertStringContainsString('semaine du 7 décembre 2026 (hiver)', $requetes[0]->prompt());
            $this->assertStringContainsString('exactement un **repas libre**', $requetes[0]->prompt());
            $this->assertStringContainsString('poisson deux fois', $requetes[0]->prompt());
            $this->assertStringContainsString('"budget_kcal_par_jour":1900', $requetes[0]->systemPrompts()[0]->content);
            $this->assertSame(PropositionMenu::JETONS_MAX, $requetes[0]->maxTokens(), 'une semaine de repas ne tient pas dans le plafond par défaut');
        });
        $this->assertSame(PropositionMenu::CAS_USAGE, EchangeLlm::query()->sole()->cas_usage);
    }

    public function test_un_menu_conforme_au_budget_est_propose_sans_avertissement(): void
    {
        $this->simulerLeModele(['repas' => array_map(fn (int $jour): array => self::repasPropose($jour, 1850), range(1, 7))]);

        $this->repasDuMenu($this->menu())
            ->callAction(TestAction::make('proposer')->table(), ['avec_repas_libre' => false])
            ->assertNotified('Menu proposé');
    }

    public function test_les_jours_hors_budget_et_le_repas_libre_absent_sont_signales(): void
    {
        // tolérance de 10 % autour de 2 000 kcal : 1 800 et 2 200 sont admis
        $repas = PropositionMenu::depuisDonnees(['repas' => [
            self::repasPropose(1, 1800),
            self::repasPropose(2, 2200),
            self::repasPropose(3, 1799),
            self::repasPropose(4, 1000), self::repasPropose(4, 1201),
            ...array_map(fn (int $jour): array => self::repasPropose($jour, 2000), [5, 6, 7]),
        ]]);

        [$libre, $budget] = PropositionMenu::avertissements($repas, 2000, true);

        $this->assertStringContainsString('repas libre demandé n\'a pas été prévu', $libre);
        $this->assertMatchesRegularExpression('/: mercredi \(1.799 kcal\), jeudi \(2.201 kcal\)\./u', $budget);
        $this->assertSame([], PropositionMenu::avertissements($repas, null, false), 'sans objectif, rien à comparer');
    }

    public function test_avec_des_calories_visees_un_jour_convient_jusqu_au_budget(): void
    {
        // 1 710 = 1 900 − 10 % ; le budget, lui, ne se dépasse pas
        $kcal = [1 => 1710, 2 => 1709, 3 => 2100, 4 => 2101, 5 => 1900, 6 => 1900, 7 => 1900];
        $repas = PropositionMenu::depuisDonnees(['repas' => array_map(self::repasPropose(...), array_keys($kcal), $kcal)]);

        [$avertissement] = PropositionMenu::avertissements($repas, 2100, false, 1900);

        $this->assertMatchesRegularExpression('/1.900 kcal visées.*2.100 kcal : mardi \(1.709 kcal\), jeudi \(2.101 kcal\)\./u', $avertissement);
    }

    public function test_le_jour_du_repas_libre_n_est_pas_compare_au_budget(): void
    {
        $repas = PropositionMenu::depuisDonnees(['repas' => [
            ['jour' => 6, 'moment' => 'Dîner', 'description' => 'Repas libre', 'kcal' => 0, 'libre' => true],
            ...array_map(fn (int $jour): array => self::repasPropose($jour, 2000), [1, 2, 3, 4, 5, 7]),
        ]]);

        $this->assertSame([], PropositionMenu::avertissements($repas, 2000, true));
    }

    public function test_un_repas_libre_non_demande_redevient_un_repas_ordinaire_sans_calories(): void
    {
        $repas = PropositionMenu::depuisDonnees(['repas' => [
            ['jour' => 6, 'moment' => 'Dîner', 'description' => 'Repas libre', 'kcal' => 0, 'libre' => true],
            ...array_map(self::repasPropose(...), [1, 2, 3, 4, 5, 7]),
        ]], avecRepasLibre: false);

        $this->assertFalse($repas[0]['is_free_meal']);
        $this->assertNull($repas[0]['indicative_kcal']);
    }

    public function test_sans_assistant_le_menu_est_inchange_et_l_echec_explique(): void
    {
        config(['laraskel-llm.fournisseur' => 'simulation']);
        $menu = $this->menu();
        MenuItem::factory()->for($menu)->create(['description' => 'Repas gardé']);

        $this->repasDuMenu($menu)
            ->callAction(TestAction::make('proposer')->table(), ['avec_repas_libre' => false])
            ->assertNotified('Proposition impossible');

        $this->assertSame(['Repas gardé'], $menu->items()->pluck('description')->all());
    }

    public function test_une_proposition_sans_repas_exploitable_est_refusee(): void
    {
        $this->expectException(EchecLlm::class);

        PropositionMenu::depuisDonnees(['repas' => [['jour' => 0, 'moment' => 'Dîner', 'description' => 'x', 'kcal' => 1, 'libre' => false]]]);
    }

    public function test_une_proposition_incomplete_laisse_le_menu_inchange_et_nomme_les_jours_manquants(): void
    {
        $menu = $this->menu();
        MenuItem::factory()->for($menu)->create(['description' => 'Repas gardé']);
        $this->simulerLeModele(['repas' => array_map(self::repasPropose(...), [1, 2, 3, 4, 5, 8])]);

        $this->repasDuMenu($menu)
            ->callAction(TestAction::make('proposer')->table(), ['avec_repas_libre' => false])
            ->assertNotified('Proposition impossible');

        $this->assertSame(['Repas gardé'], $menu->items()->pluck('description')->all());

        $this->expectException(EchecLlm::class);
        $this->expectExceptionMessage('samedi, dimanche');
        PropositionMenu::depuisDonnees(['repas' => array_map(self::repasPropose(...), [1, 2, 3, 4, 5, 8])]);
    }

    public function test_les_calories_proposees_sont_ramenees_dans_les_bornes(): void
    {
        $repas = PropositionMenu::depuisDonnees(['repas' => [
            self::repasPropose(1, -50),
            self::repasPropose(2, 1_000_000),
            ...array_map(self::repasPropose(...), [3, 4, 5, 6, 7]),
        ]]);

        $this->assertSame([0, 65535, 400], array_slice(array_column($repas, 'indicative_kcal'), 0, 3));
    }

    public function test_un_repas_du_menu_se_reprend_comme_repas_reel_ajustable(): void
    {
        $repasDuMenu = MenuItem::factory()->for($this->menu())->create(['moment' => 'Dîner', 'description' => 'Soupe de potiron, pain 40 g', 'indicative_kcal' => 450]);

        $this->repasDuMenu($repasDuMenu->weeklyMenu)
            ->assertActionHasUrl(TestAction::make('reprendre')->table($repasDuMenu), MealResource::getUrl('create', ['repas_du_menu' => $repasDuMenu->id]));

        Livewire::withQueryParams(['repas_du_menu' => $repasDuMenu->id])
            ->test(CreateMeal::class)
            ->assertSet('data.moment', 'Dîner')
            ->assertSet('data.description', 'Soupe de potiron, pain 40 g')
            ->assertSet('data.estimated_kcal', 450)
            ->assertNotified('Repris du menu')
            ->fillForm(['estimated_kcal' => 520])
            ->call('create')
            ->assertHasNoFormErrors();

        $repas = Meal::query()->sole();
        $this->assertSame(['Dîner', 'Soupe de potiron, pain 40 g', 520], [$repas->moment, $repas->description, $repas->estimated_kcal]);
        $this->assertSame(450, $repasDuMenu->refresh()->indicative_kcal, 'le menu reste un plan, distinct du journal');
    }

    public function test_les_menus_d_un_autre_utilisateur_restent_inaccessibles(): void
    {
        $autre = WeeklyMenu::factory()->for(User::factory()->create())->create(['week_start' => '2026-12-07']);
        $repasDeLAutre = MenuItem::factory()->for($autre)->create(['description' => 'Secret']);

        $this->get('/app/menus')->assertOk()->assertDontSee('Semaine du 7 décembre 2026');
        $this->get('/app/menus/'.$autre->id.'/edit')->assertNotFound();

        Livewire::withQueryParams(['repas_du_menu' => $repasDeLAutre->id])
            ->test(CreateMeal::class)
            ->assertNotified('Repas du menu introuvable')
            ->assertSet('data.description', null);

        Livewire::test(CreateWeeklyMenu::class)
            ->fillForm(['week_start' => '2026-12-07'])
            ->call('create')
            ->assertHasNoFormErrors();
    }
}
