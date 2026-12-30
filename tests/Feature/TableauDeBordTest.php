<?php

namespace Tests\Feature;

use App\Enums\TypeMesure;
use App\Filament\App\Pages\TableauDeBord;
use App\Filament\App\Resources\BodyMeasurements\Pages\ManageBodyMeasurements;
use App\Filament\App\Resources\Meals\MealResource;
use App\Filament\App\Resources\Meals\Pages\CreateMeal;
use App\Filament\App\Resources\Meals\Pages\EditMeal;
use App\Filament\App\Resources\WeighIns\Pages\ManageWeighIns;
use App\Models\BodyMeasurement;
use App\Models\Meal;
use App\Models\User;
use App\Models\WeighIn;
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

    public function test_une_saisie_refusee_reste_ouverte_avec_son_erreur(): void
    {
        Livewire::test(TableauDeBord::class)
            ->callAction('nouvellePesee', ['measured_on' => today()->toDateString(), 'weight_kg' => null])
            ->assertHasFormErrors(['weight_kg' => 'required'])
            ->assertNoRedirect();

        $this->assertSame(0, WeighIn::query()->count());
    }
}
