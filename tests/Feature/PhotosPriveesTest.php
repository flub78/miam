<?php

namespace Tests\Feature;

use App\Filament\App\Pages\Assistant;
use App\Filament\App\Resources\Meals\Pages\CreateMeal;
use App\Models\Goal;
use App\Models\Meal;
use App\Models\User;
use Filament\Actions\Testing\TestAction;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Laraskel\Llm\Models\EchangeLlm;
use Livewire\Livewire;
use Prism\Prism\Facades\Prism;
use Prism\Prism\Testing\TextResponseFake;
use Prism\Prism\ValueObjects\Usage;
use Tests\TestCase;

/**
 * Une photo ne quitte jamais le dossier de son propriétaire : un chemin
 * substitué dans l'état du formulaire (outils du navigateur) ne permet ni
 * d'envoyer à l'assistant, ni d'effacer, ni de rattacher à un repas la photo
 * d'un autre utilisateur (FR-5).
 */
class PhotosPriveesTest extends TestCase
{
    private User $utilisateur;

    private string $photoDAutrui;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-12-03 13:00');
        Storage::fake(Meal::DISQUE_PHOTOS);
        config(['laraskel-llm.fournisseur' => 'anthropic', 'laraskel-llm.modele' => 'modele-de-test']);

        $autre = User::factory()->create();
        $this->photoDAutrui = Meal::dossierPhotos($autre->id).'/assiette.jpg';
        Storage::disk(Meal::DISQUE_PHOTOS)->put($this->photoDAutrui, UploadedFile::fake()->image('assiette.jpg')->getContent());

        $this->utilisateur = User::factory()->create();
        Goal::factory()->for($this->utilisateur)->create(['effective_from' => '2026-11-01', 'daily_calorie_budget' => 1900]);
        $this->actingAs($this->utilisateur);
    }

    public function test_l_assistant_refuse_la_photo_d_un_autre_et_ne_l_efface_pas(): void
    {
        Prism::fake([TextResponseFake::make()->withText('Je vois une assiette.')->withUsage(new Usage(1, 1))]);

        Livewire::test(Assistant::class)
            ->set('data.question', 'Que voyez-vous ?')
            ->set('data.photo', ['x' => $this->photoDAutrui])
            ->call('envoyer')
            ->assertHasFormErrors(['photo'])
            ->assertSet('messages', []);

        Storage::disk(Meal::DISQUE_PHOTOS)->assertExists($this->photoDAutrui);
        $this->assertSame(0, EchangeLlm::query()->count());
    }

    public function test_l_estimation_refuse_la_photo_d_un_autre(): void
    {
        Livewire::test(CreateMeal::class)
            ->set('data.photo_paths', ['x' => $this->photoDAutrui])
            ->callAction(TestAction::make('estimer')->schemaComponent('assistant'))
            ->assertNotified('Estimation impossible');

        $this->assertSame(0, EchangeLlm::query()->count());
    }

    public function test_un_repas_ne_peut_pas_reprendre_la_photo_d_un_autre(): void
    {
        Livewire::test(CreateMeal::class)
            ->fillForm(['estimated_kcal' => 500])
            ->set('data.photo_paths', ['x' => $this->photoDAutrui])
            ->call('create')
            ->assertHasFormErrors(['photo_paths']);

        $this->assertSame(0, Meal::query()->count());
        Storage::disk(Meal::DISQUE_PHOTOS)->assertExists($this->photoDAutrui);
    }

    public function test_le_modele_refuse_une_photo_hors_du_dossier_du_proprietaire(): void
    {
        $this->expectException(\DomainException::class);

        Meal::factory()->for($this->utilisateur)->create(['photo_paths' => [$this->photoDAutrui]]);
    }

    public function test_apres_un_echec_la_photo_jointe_peut_etre_renvoyee(): void
    {
        Prism::fake([TextResponseFake::make()->withText('Belle assiette.')->withUsage(new Usage(1, 1))]);
        config(['laraskel-llm.fournisseur' => 'simulation']);

        $page = Livewire::test(Assistant::class)
            ->fillForm(['question' => 'Et ce dîner ?', 'photo' => UploadedFile::fake()->image('diner.jpg')])
            ->call('envoyer')
            ->assertNotified('L\'assistant n\'a pas pu répondre');

        config(['laraskel-llm.fournisseur' => 'anthropic']);
        $page->call('envoyer')->assertSee('Belle assiette.');

        $this->assertSame(1, EchangeLlm::query()->sole()->nb_images);
        $this->assertSame([], Storage::disk(Assistant::disquePhotos())->allFiles('assistant'));
    }
}
