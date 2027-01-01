<?php

namespace Tests\Feature;

use App\Enums\TypeMesure;
use App\Filament\App\Pages\TableauDeBord;
use App\Filament\App\Resources\BodyMeasurements\Pages\ManageBodyMeasurements;
use App\Filament\App\Resources\Meals\MealResource;
use App\Filament\App\Resources\Meals\Pages\CreateMeal;
use App\Filament\App\Resources\Meals\Pages\EditMeal;
use App\Filament\App\Resources\WeighIns\Pages\ManageWeighIns;
use App\Filament\App\Widgets\BudgetDuJour;
use App\Filament\App\Widgets\CaloriesDeLaSemaine;
use App\Filament\App\Widgets\Tendance;
use App\Models\BodyMeasurement;
use App\Models\Meal;
use App\Models\User;
use App\Models\WeighIn;
use App\Services\Nombre;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\TestCase;

/**
 * Saisies fréquentes depuis le tableau de bord, et retour au tableau de bord une
 * fois enregistrées (FR-77).
 */
class TableauDeBordTest extends TestCase
{
    private User $utilisateur;

    protected function setUp(): void
    {
        parent::setUp();
        $this->utilisateur = User::factory()->create();
        $this->actingAs($this->utilisateur);
    }

    public function test_les_trois_saisies_sont_en_tete_du_tableau_de_bord(): void
    {
        $this->get('/app')->assertOk()->assertSeeInOrder(['fi-header-actions-ctn', 'Repas', 'Pesée', 'Mensuration', 'fi-account-widget']);

        Livewire::test(TableauDeBord::class)
            ->assertActionHasUrl('nouveauRepas', MealResource::getUrl('create'))
            ->assertActionVisible('nouvellePesee')
            ->assertActionVisible('nouvelleMensuration');
    }

    #[TestWith([TableauDeBord::class, 'nouvellePesee'])]
    #[TestWith([ManageWeighIns::class, 'create'])]
    public function test_une_pesee_enregistree_ramene_au_tableau_de_bord(string $page, string $action): void
    {
        Livewire::test($page)
            ->callAction($action, ['measured_on' => today()->toDateString(), 'weight_kg' => 81.4])
            ->assertHasNoFormErrors()
            ->assertNotified()
            ->assertRedirect(TableauDeBord::getUrl());

        $pesee = WeighIn::query()->sole();
        $this->assertSame($this->utilisateur->id, $pesee->user_id);
        $this->assertEquals(81.4, $pesee->weight_kg);
    }

    #[TestWith([TableauDeBord::class, 'nouvelleMensuration'])]
    #[TestWith([ManageBodyMeasurements::class, 'create'])]
    public function test_une_mensuration_enregistree_ramene_au_tableau_de_bord(string $page, string $action): void
    {
        Livewire::test($page)
            ->callAction($action, ['kind' => TypeMesure::TourDeTaille->value, 'measured_on' => today()->toDateString(), 'value' => 92])
            ->assertHasNoFormErrors()
            ->assertNotified()
            ->assertRedirect(TableauDeBord::getUrl());

        $this->assertSame($this->utilisateur->id, BodyMeasurement::query()->sole()->user_id);
    }

    public function test_un_repas_enregistre_ramene_au_tableau_de_bord(): void
    {
        Livewire::test(CreateMeal::class)
            ->fillForm(['description' => 'soupe', 'estimated_kcal' => 300])
            ->call('create')
            ->assertHasNoFormErrors()
            ->assertNotified()
            ->assertRedirect(TableauDeBord::getUrl());
    }

    /*
     * Scénario: Corriger un repas ramène au tableau de bord
     *   Étant donné un repas déjà enregistré
     *   Quand l'utilisateur en corrige les calories et enregistre
     *   Alors la correction est conservée et confirmée
     *   Et il revient au tableau de bord
     */
    public function test_un_repas_corrige_ramene_au_tableau_de_bord(): void
    {
        $repas = Meal::factory()->for($this->utilisateur)->create(['estimated_kcal' => 300]);

        Livewire::test(EditMeal::class, ['record' => $repas->getKey()])
            ->fillForm(['estimated_kcal' => 350])
            ->call('save')
            ->assertHasNoFormErrors()
            ->assertNotified()
            ->assertRedirect(TableauDeBord::getUrl());

        $this->assertEquals(350, $repas->refresh()->estimated_kcal);
    }

    /*
     * Scénario: Modifier le dernier repas depuis le tableau de bord
     *   Étant donné le dîner d'hier, puis le déjeuner d'aujourd'hui
     *   Et un repas oublié d'avant-hier, saisi après eux
     *   Et un repas encore plus récent d'une autre personne
     *   Quand l'utilisateur ouvre le tableau de bord
     *   Alors il y voit le déjeuner d'aujourd'hui, avec son heure et ses calories
     *   Et il peut l'ouvrir pour le modifier
     *   Et aucun des autres repas n'est présenté comme le dernier
     */
    public function test_le_dernier_repas_se_modifie_depuis_le_tableau_de_bord(): void
    {
        $this->travelTo(today()->setTime(15, 0));
        $repas = Meal::factory()->for($this->utilisateur);
        $repas->create(['eaten_at' => today()->subDay()->setTime(20, 0), 'description' => 'soupe de la veille']);
        $dernier = $repas->create(['eaten_at' => today()->setTime(12, 30), 'moment' => 'Déjeuner', 'description' => 'riz <b>complet</b>', 'estimated_kcal' => 1450]);
        $repas->create(['eaten_at' => today()->subDays(2), 'description' => 'repas oublié']);
        Meal::factory()->create(['eaten_at' => today()->setTime(14, 0), 'description' => 'repas d\'un autre']);

        $this->get('/app')->assertOk()
            ->assertSeeInOrder(['Dernier repas', "Aujourd'hui à 12:30", 'Déjeuner', 'riz <b>complet</b>', Nombre::entier(1450).' kcal', MealResource::getUrl('edit', ['record' => $dernier]), 'Modifier'])
            ->assertDontSee('soupe de la veille')
            ->assertDontSee('repas oublié')
            ->assertDontSee('repas d\'un autre');

        $this->get(MealResource::getUrl('edit', ['record' => $dernier]))->assertOk();
    }

    /*
     * Scénario: Pas encore de repas
     *   Étant donné un utilisateur qui n'a enregistré aucun repas
     *   Quand il ouvre le tableau de bord
     *   Alors aucun dernier repas ne lui est présenté
     */
    public function test_sans_repas_le_tableau_de_bord_n_en_presente_aucun(): void
    {
        $this->get('/app')->assertOk()->assertDontSee('Dernier repas');
    }

    /*
     * Scénario: La journée et la semaine passent avant la tendance
     *   Quand l'utilisateur ouvre le tableau de bord
     *   Alors il y voit d'abord ses calories d'aujourd'hui
     *   Et ensuite ses calories de la semaine
     *   Et enfin la tendance de son poids
     */
    public function test_la_journee_et_la_semaine_precedent_la_tendance(): void
    {
        // Les widgets se chargent après la page : seuls leurs emplacements y figurent, pas leurs titres.
        $page = html_entity_decode($this->get('/app')->assertOk()->getContent());
        preg_match_all('/"name":"([^"]+)"/', $page, $composants);
        $blocs = array_map(fn (string $nom): string => stripslashes($nom), $composants[1]);

        $this->assertSame(
            [BudgetDuJour::class, CaloriesDeLaSemaine::class, Tendance::class],
            array_values(array_intersect($blocs, [BudgetDuJour::class, CaloriesDeLaSemaine::class, Tendance::class])),
        );
    }

    public function test_une_saisie_refusee_reste_ouverte_avec_son_erreur(): void
    {
        Livewire::test(TableauDeBord::class)
            ->callAction('nouvellePesee', ['measured_on' => today()->toDateString(), 'weight_kg' => null])
            ->assertHasFormErrors(['weight_kg' => 'required'])
            ->assertNoRedirect();

        $this->assertSame(0, WeighIn::query()->count());
    }
}
