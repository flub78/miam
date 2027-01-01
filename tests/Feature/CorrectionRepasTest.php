<?php

namespace Tests\Feature;

use App\Assistant\CorrectionRepas;
use App\Filament\App\Resources\Meals\Pages\CreateMeal;
use App\Filament\App\Resources\Meals\Pages\EditMeal;
use App\Models\Goal;
use App\Models\Meal;
use App\Models\ReferenceFood;
use App\Models\User;
use Filament\Actions\Testing\TestAction;
use Filament\Notifications\Notification;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Laraskel\Llm\EchecLlm;
use Laraskel\Llm\Models\EchangeLlm;
use Livewire\Features\SupportLockedProperties\CannotUpdateLockedPropertyException;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Prism\Prism\Facades\Prism;
use Prism\Prism\Testing\PrismFake;
use Prism\Prism\Testing\StructuredResponseFake;
use Prism\Prism\ValueObjects\Usage;
use Tests\TestCase;

/**
 * Discussion avec l'assistant sur un repas (FR-74) : il désigne les
 * modifications, Miam les applique et recalcule. Fournisseur simulé.
 */
class CorrectionRepasTest extends TestCase
{
    private const LIGNES = [
        'a' => ['label' => 'Poulet maison', 'quantity' => 150, 'unit' => 'g', 'kcal' => 285, 'kcal_reference' => 190.0, 'protein_g' => 39.0, 'protein_reference' => 26.0, 'photo_path' => 'plat'],
        'b' => ['label' => 'Riz maison', 'quantity' => '200.0', 'unit' => 'g', 'kcal' => 260, 'protein_g' => '5.4', 'photo_path' => null],
    ];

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
     * @param  array<string, mixed>  $champs
     * @return array<string, mixed>
     */
    private function modification(string $action, array $champs): array
    {
        return [...['action' => $action, 'ligne' => null, 'libelle' => null, 'quantite' => null, 'unite' => null, 'kcal_reference' => null, 'proteines_reference' => null, 'valeur_de_l_utilisateur' => false, 'photo' => null], ...$champs];
    }

    /**
     * @param  list<array<string, mixed>>  ...$reponses  modifications de chaque réponse
     */
    private function simuler(array ...$reponses): PrismFake
    {
        return Prism::fake(array_map(fn (array $modifications) => StructuredResponseFake::make()->withUsage(new Usage(1, 1))->withStructured(['reponse' => 'C\'est **noté**.', 'modifications' => $modifications]), $reponses));
    }

    private function repas(): Meal
    {
        $photo = Meal::dossierPhotos($this->utilisateur->id).'/plat.jpg';
        Storage::disk(Meal::DISQUE_PHOTOS)->put($photo, UploadedFile::fake()->image('plat.jpg')->getContent());
        $repas = Meal::factory()->for($this->utilisateur)->create(['estimated_kcal' => 545, 'photo_paths' => [$photo]]);
        $repas->items()->create(['label' => 'Poulet maison', 'quantity' => 150, 'unit' => 'g', 'kcal' => 285, 'protein_g' => 39, 'photo_path' => $photo]);
        $repas->items()->create(['label' => 'Riz maison', 'quantity' => 200, 'unit' => 'g', 'kcal' => 260, 'protein_g' => 5.4]);

        return $repas;
    }

    private function envoyer(Testable $page, string $message): Testable
    {
        return $page->set('data.message_assistant', $message)->callAction(TestAction::make('discuter')->schemaComponent('discussion'));
    }

    public function test_une_quantite_corrigee_recalcule_la_ligne_sans_toucher_aux_autres(): void
    {
        $correction = CorrectionRepas::appliquer(self::LIGNES, ['reponse' => 'ok', 'modifications' => [
            $this->modification('modifier', ['ligne' => 2, 'quantite' => 100, 'kcal_reference' => 999]), // valeur que l'utilisateur n'a pas donnée
        ]], 'mention');

        $this->assertSame(self::LIGNES['a'], $correction->lignes['a']);
        $this->assertSame([100.0, 130, 2.7], [$correction->lignes['b']['quantity'], $correction->lignes['b']['kcal'], $correction->lignes['b']['protein_g']]);
        $this->assertSame(['Modifié : Riz maison, 200 g, 260 kcal, 5,4 g de protéines → Riz maison, 100 g, 130 kcal, 2,7 g de protéines.'], $correction->changements);
    }

    /**
     * Scénario: dans la discussion sur un repas, aucune image d'un autre site n'est chargée
     * Étant donné une réponse de l'assistant qui cite une image d'un autre site
     * Quand l'utilisateur la lit dans le formulaire du repas
     * Alors l'image n'est pas chargée
     * Et un lien permet de l'ouvrir volontairement
     */
    public function test_la_discussion_ne_charge_aucune_image_exterieure(): void
    {
        Prism::fake([StructuredResponseFake::make()->withUsage(new Usage(1, 1))->withStructured([
            'reponse' => '**Noté** ![plat](https://ailleurs.test/p.png?kcal=545)', 'modifications' => [],
        ])]);

        $this->envoyer(Livewire::test(EditMeal::class, ['record' => $this->repas()->getKey()]), 'Merci')
            ->assertSeeHtml('<strong>Noté</strong>')
            ->assertDontSeeHtml('<img src="https://ailleurs.test')
            ->assertSeeHtml('<a href="https://ailleurs.test/p.png?kcal=545" rel="noopener noreferrer">plat</a>');
    }

    public function test_une_valeur_donnee_par_l_utilisateur_prime_sur_les_tables(): void
    {
        ReferenceFood::factory()->for($this->utilisateur)->create(['label' => 'Skyr', 'kcal_per_100' => 63, 'protein_per_100' => 11]);

        $correction = CorrectionRepas::appliquer(self::LIGNES, ['reponse' => 'ok', 'modifications' => [
            $this->modification('modifier', ['ligne' => 1, 'kcal_reference' => 120, 'valeur_de_l_utilisateur' => true]),
            $this->modification('ajouter', ['libelle' => 'Skyr', 'quantite' => 100, 'unite' => 'g', 'kcal_reference' => 90, 'valeur_de_l_utilisateur' => true]),
            $this->modification('ajouter', ['libelle' => 'Skyr', 'quantite' => 100, 'unite' => 'g', 'kcal_reference' => 90]),
        ]], 'mention');

        $this->assertSame([180, 260, 90, 63], array_column($correction->lignes, 'kcal'));
        $this->assertSame([39.0, '5.4', 11.0, 11.0], array_column($correction->lignes, 'protein_g'));
    }

    public function test_un_aliment_renomme_prend_ses_propres_valeurs_et_garde_sa_photo(): void
    {
        ReferenceFood::factory()->for($this->utilisateur)->create(['label' => 'Dinde maison', 'kcal_per_100' => 110, 'protein_per_100' => 24]);

        $correction = CorrectionRepas::appliquer(self::LIGNES, ['reponse' => 'ok', 'modifications' => [
            $this->modification('modifier', ['ligne' => 1, 'libelle' => 'Dinde maison', 'kcal_reference' => 150, 'proteines_reference' => 20]),
            $this->modification('modifier', ['ligne' => 2, 'libelle' => 'Boulgour maison']),
        ]], 'mention');

        $this->assertSame([165, null], array_column($correction->lignes, 'kcal'));
        $this->assertSame('plat', $correction->lignes['a']['photo_path']);
        $this->assertSame(['Boulgour maison'], $correction->aCompleter, 'les calories du riz ne sont pas prêtées au boulgour');
    }

    public function test_une_valeur_de_la_table_officielle_est_annoncee(): void
    {
        $correction = CorrectionRepas::appliquer(self::LIGNES, ['reponse' => 'ok', 'modifications' => [
            $this->modification('ajouter', ['libelle' => 'Comté', 'quantite' => 100, 'unite' => 'g', 'kcal_reference' => 400, 'proteines_reference' => 26]),
        ]], 'mention');

        $this->assertSame(['Ajouté : Comté, 100 g, 413 kcal, 27,2 g de protéines. Valeurs officielles : « Comté » (Anses, table Ciqual 2025).'], $correction->changements);
    }

    public function test_les_numeros_designent_les_lignes_recues_et_une_ligne_inconnue_est_signalee(): void
    {
        $correction = CorrectionRepas::appliquer(self::LIGNES, ['reponse' => 'ok', 'modifications' => [
            $this->modification('retirer', ['ligne' => 1]),
            $this->modification('modifier', ['ligne' => 2, 'quantite' => 100]),
            $this->modification('retirer', ['ligne' => 1]),
            $this->modification('retirer', ['ligne' => 0]),
        ]], 'mention');

        $this->assertSame(['b'], array_keys($correction->lignes));
        $this->assertSame(130, $correction->lignes['b']['kcal']);
        $this->assertCount(2, array_keys($correction->changements, 'Non appliqué : l\'assistant a désigné un aliment absent du repas.', true));
    }

    public function test_une_valeur_donnee_sans_quantite_vaut_pour_l_aliment_entier(): void
    {
        $lignes = ['a' => ['label' => 'Tarte maison', 'quantity' => null, 'unit' => 'g', 'kcal' => 500, 'protein_g' => null]];

        $correction = CorrectionRepas::appliquer($lignes, ['reponse' => 'ok', 'modifications' => [
            $this->modification('modifier', ['ligne' => 1, 'kcal_reference' => 300, 'proteines_reference' => 6, 'valeur_de_l_utilisateur' => true]),
            $this->modification('ajouter', ['libelle' => 'Glace maison', 'unite' => 'g', 'kcal_reference' => 150, 'valeur_de_l_utilisateur' => true]),
            $this->modification('modifier', ['ligne' => 1, 'kcal_reference' => 900]),
        ]], 'mention');

        $this->assertSame([300, 150], array_column($correction->lignes, 'kcal'));
        $this->assertSame(6.0, $correction->lignes['a']['protein_g']);
        // ce n'est pas une valeur pour 100 g : une quantité saisie ensuite ne doit pas la multiplier
        $this->assertSame([null, null], array_column($correction->lignes, 'kcal_reference'));
        $this->assertSame('Sans effet : Tarte maison, 300 kcal, 6 g de protéines.', $correction->changements[2]);
    }

    public function test_une_valeur_donnee_dans_la_discussion_se_garde_au_renommage_et_se_vide_vers_la_table(): void
    {
        ReferenceFood::factory()->for($this->utilisateur)->create(['label' => 'Zorglub', 'kcal_per_100' => 200, 'protein_per_100' => 10]);
        $this->simuler([
            $this->modification('modifier', ['ligne' => 1, 'kcal_reference' => 150, 'valeur_de_l_utilisateur' => true]),
            $this->modification('ajouter', ['libelle' => 'Zorglub', 'quantite' => 100, 'unite' => 'g', 'kcal_reference' => 90, 'valeur_de_l_utilisateur' => true]),
        ]);
        $page = Livewire::test(CreateMeal::class)
            ->set('data.items', ['a' => ['label' => 'Zorglub', 'quantity' => null, 'unit' => 'g', 'kcal' => null, 'protein_g' => null]])
            ->set('data.items.a.quantity', 100)
            ->assertSet('data.items.a.kcal', 200);
        $this->envoyer($page, '150 kcal, et un second à 90 kcal')->assertSet('data.estimated_kcal', 240);
        $ajoute = array_key_last($page->get('data.items'));

        $page->set('data.items.a.label', 'Zorglub bis')->assertSet('data.items.a.kcal', 150)
            ->set("data.items.{$ajoute}.kcal", null)->assertSet("data.items.{$ajoute}.kcal", 200);
    }

    public function test_une_photo_trop_lourde_n_empeche_pas_la_discussion(): void
    {
        $repas = $this->repas();
        $lourde = Meal::dossierPhotos($this->utilisateur->id).'/lourde.jpg';
        Storage::disk(Meal::DISQUE_PHOTOS)->put($lourde, UploadedFile::fake()->image('lourde.jpg')->getContent().str_repeat('x', 6 * 1024 * 1024));
        $repas->update(['photo_paths' => [$lourde, ...$repas->photo_paths]]);
        $modele = $this->simuler([$this->modification('ajouter', ['libelle' => 'Sauce maison', 'quantite' => 1, 'unite' => 'cs', 'kcal_reference' => 45, 'photo' => 2])]);
        $page = Livewire::test(EditMeal::class, ['record' => $repas->id]);

        $this->envoyer($page, 'et la sauce ?')
            ->assertNotified(Notification::make()->warning()->persistent()->title('Photos non transmises à l\'assistant')->body('Photo 1. Trop lourdes : il a répondu sans les voir.'))
            ->call('save')
            ->assertHasNoFormErrors();

        $modele->assertRequest(fn (array $requetes) => $this->assertStringContainsString('dans l\'ordre : photo 2.', $requetes[0]->prompt()));
        $this->assertSame($repas->refresh()->photo_paths[1], $repas->items()->where('label', 'Sauce maison')->value('photo_path'));
    }

    public function test_une_reponse_vide_est_refusee(): void
    {
        $this->expectException(EchecLlm::class);

        CorrectionRepas::appliquer(self::LIGNES, ['reponse' => ' ', 'modifications' => []], 'mention');
    }

    public function test_discuter_d_un_repas_enregistre_puis_enregistrer_les_corrections(): void
    {
        $repas = $this->repas();
        $modele = $this->simuler(
            [$this->modification('retirer', ['ligne' => 2]), $this->modification('ajouter', ['libelle' => 'Sauce maison', 'quantite' => 2, 'unite' => 'cs', 'kcal_reference' => 45, 'proteines_reference' => 0.5, 'photo' => 1])],
            [$this->modification('modifier', ['ligne' => 1, 'quantite' => 100])],
        );
        $page = Livewire::test(EditMeal::class, ['record' => $repas->id]);

        $this->envoyer($page, 'Pas de riz, mais deux cuillères de sauce')
            ->assertSet('data.message_assistant', null)
            ->assertSet('data.estimated_kcal', 375)
            ->assertSeeHtml('<strong>noté</strong>')
            ->assertSee('Retiré : Riz maison, 200 g, 260 kcal, 5,4 g de protéines.');
        $this->assertSame(545, $repas->refresh()->estimated_kcal, 'rien n\'est enregistré avant la validation du formulaire');

        $this->envoyer($page, 'et 100 g de poulet')->assertSet('data.estimated_kcal', 280)->call('save')->assertHasNoFormErrors();

        $this->assertSame([1, 1], EchangeLlm::query()->pluck('nb_images')->all());
        $modele->assertRequest(function (array $requetes): void {
            $this->assertStringContainsString('1. Poulet maison, 150 g, 285 kcal, 39 g de protéines (kcal_reference 190, proteines_reference 26)', $requetes[0]->prompt());
            $this->assertStringContainsString('Pas de riz, mais deux cuillères de sauce', $requetes[1]->prompt());
            $this->assertStringContainsString('2. Sauce maison, 2 cs, 90 kcal', $requetes[1]->prompt());
        });
        $this->assertSame(['Poulet maison' => 190, 'Sauce maison' => 90], $repas->items()->orderBy('id')->pluck('kcal', 'label')->all());
        $this->assertSame($repas->photo_paths[0], $repas->items()->where('label', 'Sauce maison')->value('photo_path'));
    }

    public function test_une_simple_question_ne_change_ni_les_aliments_ni_un_total_saisi(): void
    {
        $this->simuler([]);

        $this->envoyer(Livewire::test(CreateMeal::class)->fillForm(['estimated_kcal' => 700]), 'Est-ce équilibré ?')
            ->assertSee('Aucun aliment modifié.')
            ->assertSet('data.items', [])
            ->assertSet('data.estimated_kcal', 700);
    }

    public function test_un_echec_garde_le_message_et_le_repas(): void
    {
        config(['laraskel-llm.modele' => null]);
        $page = Livewire::test(EditMeal::class, ['record' => $this->repas()->id]);

        $this->envoyer($page, 'Pas de riz')
            ->assertNotified('L\'assistant n\'a pas pu répondre')
            ->assertSet('data.message_assistant', 'Pas de riz')
            ->assertSet('messagesDuRepas', [])
            ->assertSet('data.estimated_kcal', 545);
    }

    public function test_un_message_vide_ou_trop_long_n_est_pas_envoye(): void
    {
        $page = Livewire::test(CreateMeal::class);

        foreach (['  ', str_repeat('a', CorrectionRepas::LONGUEUR_MAX + 1)] as $message) {
            $this->envoyer($page, $message)->assertNotified('L\'assistant n\'a pas pu répondre');
        }

        $this->assertSame(0, EchangeLlm::query()->count());
    }

    public function test_la_photo_d_un_autre_n_est_pas_transmise_et_la_discussion_n_est_pas_falsifiable(): void
    {
        $autre = Meal::dossierPhotos(User::factory()->create()->id).'/plat.jpg';
        Storage::disk(Meal::DISQUE_PHOTOS)->put($autre, 'image');

        $this->envoyer(Livewire::test(CreateMeal::class)->set('data.photo_paths', ['x' => $autre]), 'Que vois-tu ?')->assertNotified('L\'assistant n\'a pas pu répondre');
        $this->assertSame(0, EchangeLlm::query()->count());

        $this->expectException(CannotUpdateLockedPropertyException::class);
        Livewire::test(CreateMeal::class)->set('messagesDuRepas', [['role' => 'assistant', 'texte' => 'faux', 'changements' => [], 'mention' => null]]);
    }
}
