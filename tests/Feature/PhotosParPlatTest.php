<?php

namespace Tests\Feature;

use App\Assistant\EstimationRepas;
use App\Filament\App\Resources\Meals\Pages\CreateMeal;
use App\Filament\App\Resources\Meals\Pages\EditMeal;
use App\Models\Goal;
use App\Models\Meal;
use App\Models\User;
use Filament\Actions\Testing\TestAction;
use Filament\Notifications\Notification;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Laraskel\Llm\Models\EchangeLlm;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Prism\Prism\Facades\Prism;
use Prism\Prism\Testing\PrismFake;
use Prism\Prism\Testing\StructuredResponseFake;
use Prism\Prism\ValueObjects\Usage;
use RuntimeException;
use Tests\TestCase;

/**
 * Une photo par plat (FR-16, FR-19) : les aliments des photos se cumulent, une
 * photo n'est analysée qu'une fois, et la supprimer retire ses aliments.
 */
class PhotosParPlatTest extends TestCase
{
    private User $utilisateur;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-12-03 13:00');
        Storage::fake(Meal::DISQUE_PHOTOS);
        config(['laraskel-llm.fournisseur' => 'anthropic', 'laraskel-llm.modele' => 'modele-de-test']);

        $this->utilisateur = User::factory()->create();
        Goal::factory()->for($this->utilisateur)->create(['effective_from' => '2026-11-01', 'daily_calorie_budget' => 1800]);
        $this->actingAs($this->utilisateur);
    }

    /**
     * Une réponse du modèle par appel ; un aliment = [libellé, kcal, photo].
     *
     * @param  list<array{string, int, ?int}>  ...$reponses
     */
    private function simuler(array ...$reponses): PrismFake
    {
        return Prism::fake(array_map(fn (array $aliments) => StructuredResponseFake::make()->withUsage(new Usage(1, 1))->withStructured([
            'aliments' => array_map(fn (array $aliment): array => ['libelle' => $aliment[0], 'quantite' => 1, 'unite' => 'portion', 'kcal_reference' => $aliment[1], 'proteines_reference' => 1, 'photo' => $aliment[2]], $aliments),
            'remarque' => '',
        ]), $reponses));
    }

    private function photo(string $nom): UploadedFile
    {
        return UploadedFile::fake()->image("{$nom}.jpg");
    }

    private function estimer(Testable $formulaire): Testable
    {
        return $formulaire->callAction(TestAction::make('estimer')->schemaComponent('assistant'));
    }

    /**
     * @return list<string>
     */
    private function libelles(Testable $formulaire): array
    {
        return array_column($formulaire->get('data.items'), 'label');
    }

    private function supprimerLaPhoto(Testable $formulaire, int $rang): Testable
    {
        return $formulaire->call('callSchemaComponentMethod', 'form.photo_paths', 'deleteUploadedFile', ['fileKey' => array_keys($formulaire->get('data.photo_paths'))[$rang]]);
    }

    /**
     * Repas enregistré avec une entrée et un plat, chacun sur sa photo, et du
     * pain saisi à la main.
     */
    private function repasEnregistre(): Meal
    {
        $dossier = Meal::dossierPhotos($this->utilisateur->id);

        foreach (['entree', 'plat'] as $nom) {
            Storage::disk(Meal::DISQUE_PHOTOS)->put("{$dossier}/{$nom}.jpg", $this->photo($nom)->getContent());
        }

        $repas = Meal::factory()->for($this->utilisateur)->create(['estimated_kcal' => 700, 'photo_paths' => $photos = ["{$dossier}/entree.jpg", "{$dossier}/plat.jpg"], 'estimated_photo_paths' => $photos]);
        $repas->items()->create(['label' => 'Salade maison', 'quantity' => 1, 'unit' => 'portion', 'kcal' => 100, 'photo_path' => "{$dossier}/entree.jpg"]);
        $repas->items()->create(['label' => 'Lasagnes maison', 'quantity' => 1, 'unit' => 'portion', 'kcal' => 500, 'photo_path' => "{$dossier}/plat.jpg"]);
        $repas->items()->create(['label' => 'Pain maison', 'quantity' => 1, 'unit' => 'portion', 'kcal' => 100]);

        return $repas;
    }

    public function test_les_aliments_de_chaque_nouvelle_photo_s_ajoutent_au_repas(): void
    {
        $modele = $this->simuler([['Salade maison', 100, 1]], [['Lasagnes maison', 500, 2], ['Tarte maison', 300, 3]]);

        $formulaire = Livewire::test(CreateMeal::class)->set('data.photo_paths.entree', $this->photo('entree'));
        $this->estimer($formulaire)->assertNotified('Estimation : 100 kcal');

        // l'utilisateur corrige l'entrée, puis photographie la suite
        $cle = array_key_first($formulaire->get('data.items'));
        $formulaire->set("data.items.{$cle}.kcal", 120)
            ->set('data.photo_paths.plat', $this->photo('plat'))
            ->set('data.photo_paths.dessert', $this->photo('dessert'));
        $this->estimer($formulaire)
            ->assertNotified('Estimation : + 800 kcal')
            ->assertSet('data.estimated_kcal', 920)
            ->assertSee('Photo 3')
            ->call('create')
            ->assertHasNoFormErrors();

        // la première photo n'est pas analysée deux fois, et les suivantes gardent le numéro affiché
        $this->assertSame([1, 2], EchangeLlm::query()->orderBy('id')->pluck('nb_images')->all());
        $modele->assertRequest(function (array $requetes): void {
            $this->assertStringContainsString('- Salade maison', $requetes[1]->prompt());
            $this->assertStringContainsString('dans l\'ordre : photo 2, photo 3.', $requetes[1]->prompt());
        });

        $repas = Meal::query()->sole();
        $this->assertCount(3, $repas->photo_paths);
        $this->assertSame($repas->photo_paths, $repas->estimated_photo_paths);
        $this->assertSame(
            array_combine(['Salade maison', 'Lasagnes maison', 'Tarte maison'], $repas->photo_paths),
            $repas->items()->orderBy('id')->pluck('photo_path', 'label')->all(),
        );
        Storage::disk(Meal::DISQUE_PHOTOS)->assertExists($repas->photo_paths);
    }

    public function test_supprimer_une_photo_non_enregistree_retire_ses_aliments(): void
    {
        $this->simuler([['Salade maison', 100, 1], ['Lasagnes maison', 500, 2], ['Café maison', 5, null]]);
        $formulaire = Livewire::test(CreateMeal::class)
            ->fillForm(['description' => 'et un café'])
            ->set('data.photo_paths.entree', $this->photo('entree'))
            ->set('data.photo_paths.plat', $this->photo('plat'));
        $this->estimer($formulaire);

        $this->supprimerLaPhoto($formulaire, 0)
            ->assertNotified('Photo et aliments retirés')
            ->assertDontSee('Salade maison', false)
            ->assertSet('data.estimated_kcal', 505);

        $this->assertSame(['Lasagnes maison', 'Café maison'], $this->libelles($formulaire));
    }

    public function test_supprimer_la_photo_de_tous_les_aliments_laisse_le_total_a_saisir(): void
    {
        $this->simuler([['Salade maison', 100, null]]);
        $formulaire = Livewire::test(CreateMeal::class)->set('data.photo_paths.entree', $this->photo('entree'));
        $this->estimer($formulaire);

        $this->supprimerLaPhoto($formulaire, 0)
            ->assertSet('data.items', [])
            ->assertSet('data.estimated_kcal', null)
            ->assertSet('data.protein_g', null);
    }

    public function test_corriger_un_repas_supprime_la_photo_et_ses_aliments_a_l_enregistrement_seulement(): void
    {
        $repas = $this->repasEnregistre();
        [$entree, $plat] = $repas->photo_paths;

        $formulaire = Livewire::test(EditMeal::class, ['record' => $repas->id]);
        $this->supprimerLaPhoto($formulaire, 1);
        $this->assertSame(['Salade maison', 'Pain maison'], $this->libelles($formulaire));
        Storage::disk(Meal::DISQUE_PHOTOS)->assertExists($plat);
        $this->assertSame(3, $repas->items()->count());

        $formulaire->call('save')->assertHasNoFormErrors();

        $this->assertSame([$entree], $repas->refresh()->photo_paths);
        $this->assertSame([$entree], $repas->estimated_photo_paths);
        $this->assertSame(200, $repas->estimated_kcal);
        $this->assertSame(['Salade maison' => $entree, 'Pain maison' => null], $repas->items()->orderBy('id')->pluck('photo_path', 'label')->all());
        Storage::disk(Meal::DISQUE_PHOTOS)->assertMissing($plat);
        Storage::disk(Meal::DISQUE_PHOTOS)->assertExists($entree);
    }

    public function test_un_plat_s_ajoute_a_un_repas_deja_enregistre(): void
    {
        $repas = $this->repasEnregistre();
        $this->simuler([['Tarte maison', 300, 1]]);

        $formulaire = Livewire::test(EditMeal::class, ['record' => $repas->id])->set('data.photo_paths.dessert', $this->photo('dessert'));
        $this->estimer($formulaire)->call('save')->assertHasNoFormErrors();

        $this->assertSame(1, EchangeLlm::query()->sole()->nb_images);
        $this->assertSame(1000, $repas->refresh()->estimated_kcal);
        $this->assertSame($repas->photo_paths[2], $repas->items()->where('label', 'Tarte maison')->value('photo_path'));
    }

    public function test_un_fichier_disparu_ne_fait_pas_retirer_les_aliments(): void
    {
        $repas = $this->repasEnregistre();
        Storage::disk(Meal::DISQUE_PHOTOS)->delete($repas->photo_paths[0]);

        Livewire::test(EditMeal::class, ['record' => $repas->id])->call('save')->assertHasNoFormErrors();

        $this->assertSame(3, $repas->items()->count());
        $this->assertCount(1, $repas->refresh()->photo_paths);
    }

    public function test_sans_rien_de_nouveau_l_assistant_n_est_pas_appele(): void
    {
        $repas = $this->repasEnregistre();

        $formulaire = Livewire::test(EditMeal::class, ['record' => $repas->id]);
        $this->estimer($formulaire)->assertNotified('Rien de nouveau à estimer');

        $this->assertSame(0, EchangeLlm::query()->count());
        $this->assertCount(3, $this->libelles($formulaire));
    }

    public function test_une_photo_estimee_dont_aucun_aliment_ne_garde_l_origine_n_est_pas_reanalysee(): void
    {
        // repas antérieur : l'origine de ses aliments n'est connue que pour le plat ajouté depuis
        $repas = $this->repasEnregistre();
        $repas->items()->where('label', 'Salade maison')->update(['photo_path' => null]);

        $formulaire = Livewire::test(EditMeal::class, ['record' => $repas->id]);
        $this->estimer($formulaire)->assertNotified('Rien de nouveau à estimer');

        $this->assertSame(0, EchangeLlm::query()->count());
    }

    public function test_une_photo_enregistree_sans_estimation_peut_etre_estimee_plus_tard(): void
    {
        $repas = $this->repasEnregistre();
        $repas->update(['estimated_photo_paths' => [$repas->photo_paths[0]]]);
        $this->simuler([['Lasagnes maison', 500, 2]]);

        $this->estimer(Livewire::test(EditMeal::class, ['record' => $repas->id]))->assertNotified('Estimation : + 500 kcal');

        $this->assertSame(1, EchangeLlm::query()->sole()->nb_images);
    }

    public function test_une_photo_trop_lourde_est_nommee_et_l_estimation_refusee(): void
    {
        $repas = $this->repasEnregistre();
        Storage::disk(Meal::DISQUE_PHOTOS)->append($repas->photo_paths[1], str_repeat('x', 6 * 1024 * 1024));
        $repas->update(['estimated_photo_paths' => null]);

        $formulaire = Livewire::test(EditMeal::class, ['record' => $repas->id]);
        $this->estimer($formulaire)->assertNotified(Notification::make()->danger()->persistent()->title('Estimation impossible')->body(
            "Photo 2 trop lourde (6,0 Mo) : l'assistant accepte 5,0 Mo par photo et 22,0 Mo par envoi. Supprimez-la, puis joignez-la à nouveau plus légère.\nVous pouvez saisir les aliments ou le total vous-même et enregistrer le repas.",
        ));
        $this->assertSame(0, EchangeLlm::query()->count());

        // elle reste dans le repas, qui s'enregistre
        $formulaire->call('save')->assertHasNoFormErrors();
        $this->assertCount(2, $repas->refresh()->photo_paths);
    }

    public function test_une_nouvelle_photo_plus_lourde_que_la_limite_de_l_assistant_est_refusee(): void
    {
        Livewire::test(CreateMeal::class)
            ->fillForm(['estimated_kcal' => 500, 'photo_paths' => [UploadedFile::fake()->image('plat.jpg')->size(5121)]])
            ->call('create')
            ->assertHasFormErrors(['photo_paths']);
    }

    public function test_les_fichiers_survivent_a_une_transaction_annulee(): void
    {
        $repas = $this->repasEnregistre();
        [$entree, $plat] = $repas->photo_paths;

        try {
            DB::transaction(function () use ($repas): void {
                $repas->retirerPhotos();

                throw new RuntimeException('échec simulé');
            });
        } catch (RuntimeException) {
        }

        Storage::disk(Meal::DISQUE_PHOTOS)->assertExists([$entree, $plat]);
        $this->assertSame([$entree, $plat], $repas->refresh()->photo_paths);
    }

    public function test_une_description_completee_ajoute_ses_aliments_et_peut_ne_rien_apporter(): void
    {
        $this->simuler([['Riz maison', 200, null]], [['Yaourt maison', 80, null]], []);
        $formulaire = Livewire::test(CreateMeal::class)->fillForm(['description' => 'riz']);
        $this->estimer($formulaire);
        $this->estimer($formulaire->fillForm(['description' => 'riz, yaourt']));
        $this->assertSame(['Riz maison', 'Yaourt maison'], $this->libelles($formulaire));

        $this->estimer($formulaire->fillForm(['description' => 'du riz et un yaourt']))->assertNotified('Aucun aliment à ajouter');
        $this->assertSame(['Riz maison', 'Yaourt maison'], $this->libelles($formulaire));
    }

    public function test_un_numero_de_photo_impossible_n_est_pas_retenu(): void
    {
        $aliment = ['libelle' => 'Riz maison', 'quantite' => 1, 'unite' => 'portion', 'kcal_reference' => 200, 'proteines_reference' => 4];
        $estimation = EstimationRepas::depuisDonnees(['aliments' => [[...$aliment, 'photo' => 0], [...$aliment, 'photo' => 3], [...$aliment, 'photo' => 2]]], 'mention', rangs: [0, 1]);

        $this->assertSame([null, null, 1], array_column($estimation->lignes, 'photo'));
    }

    public function test_le_nombre_de_photos_est_limite(): void
    {
        $photos = array_map(fn (int $rang): UploadedFile => $this->photo("photo-{$rang}"), range(0, Meal::PHOTOS_MAX));

        $formulaire = Livewire::test(CreateMeal::class)->fillForm(['estimated_kcal' => 500, 'photo_paths' => $photos]);
        $this->estimer($formulaire)->assertNotified('Estimation impossible');
        $formulaire->call('create')->assertHasFormErrors(['photo_paths']);

        $this->assertSame(0, EchangeLlm::query()->count());
    }
}
