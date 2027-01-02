<?php

namespace Tests\Feature;

use App\Assistant\EstimationRepas;
use App\Filament\App\Resources\Meals\Pages\CreateMeal;
use App\Filament\App\Resources\Meals\Pages\EditMeal;
use App\Models\Goal;
use App\Models\Meal;
use App\Models\ReferenceFood;
use App\Models\User;
use App\Services\Ciqual;
use Filament\Actions\Testing\TestAction;
use Filament\Notifications\Notification;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\Storage;
use Laraskel\Llm\EchecLlm;
use Laraskel\Llm\Models\EchangeLlm;
use Livewire\Livewire;
use Prism\Prism\Facades\Prism;
use Prism\Prism\Testing\PrismFake;
use Prism\Prism\Testing\StructuredResponseFake;
use Prism\Prism\ValueObjects\Usage;
use ReflectionProperty;
use RuntimeException;
use Tests\TestCase;

/**
 * Estimation d'un repas par l'assistant (FR-15, FR-16, FR-25) et parcours
 * CU-1 dans le formulaire de repas, avec un fournisseur simulé par
 * `Prism::fake()` : aucun appel réseau.
 */
class EstimationRepasTest extends TestCase
{
    private User $utilisateur;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-12-03 13:00');
        config(['laraskel-llm.fournisseur' => 'anthropic', 'laraskel-llm.modele' => 'modele-de-test']);

        $this->utilisateur = User::factory()->create();
        Goal::factory()->for($this->utilisateur)->create(['effective_from' => '2026-11-01', 'daily_calorie_budget' => 1800]);
        $riz = new ReferenceFood(['label' => 'Riz basmati cuit', 'kcal_per_100' => 130, 'protein_per_100' => 2.7]);
        $riz->user_id = $this->utilisateur->id;
        $riz->save();
        $this->actingAs($this->utilisateur);
    }

    /**
     * Réponse du modèle : riz (connu de la table, 130 kcal/100 g), poulet et
     * sauce (inconnus, valeur estimée), ligne sans libellé.
     *
     * @return array<string, mixed>
     */
    private function reponseDuModele(): array
    {
        return [
            'aliments' => [
                ['libelle' => 'riz basmati cuit', 'quantite' => 200, 'unite' => 'g', 'kcal_reference' => null, 'proteines_reference' => 2.5],
                ['libelle' => 'Poulet maison', 'quantite' => 150, 'unite' => 'g', 'kcal_reference' => 190, 'proteines_reference' => 26],
                ['libelle' => 'Sauce curry', 'quantite' => 2, 'unite' => 'cuillère', 'kcal_reference' => 45.2, 'proteines_reference' => 0.5],
                ['libelle' => '  ', 'quantite' => 10, 'unite' => 'g', 'kcal_reference' => 50],
            ],
            'remarque' => 'La quantité de sauce est difficile à juger sur la photo.',
        ];
    }

    private function simulerLeModele(): PrismFake
    {
        return Prism::fake([StructuredResponseFake::make()->withStructured($this->reponseDuModele())->withUsage(new Usage(800, 120))]);
    }

    /*
     * Scénario: Les valeurs d'un repas estimé viennent d'abord de ce qui est connu
     *   Étant donné un riz de ma table, un poulet et une sauce que je n'ai jamais notés
     *   Quand l'assistant reconnaît ces aliments
     *   Alors le riz prend les calories et protéines de ma table, et ses autres nutriments de la table officielle
     *   Et le poulet et la sauce prennent l'estimation de l'assistant
     *   Et les nutriments que personne ne donne restent inconnus
     */
    public function test_miam_calcule_les_calories_depuis_la_table_ou_la_valeur_estimee(): void
    {
        $estimation = EstimationRepas::depuisDonnees($this->reponseDuModele(), 'mention');

        $this->assertSame([
            ['label' => 'riz basmati cuit', 'quantity' => 200.0, 'unit' => 'g', 'kcal' => 260, 'kcal_reference' => 130.0, 'protein_g' => 5.4, 'protein_reference' => 2.7, 'carb_g' => 65.8, 'carb_reference' => 32.9, 'fat_g' => 0.8, 'fat_reference' => 0.4, 'fiber_g' => 0.0, 'fiber_reference' => 0.0, 'photo' => null],
            ['label' => 'Poulet maison', 'quantity' => 150.0, 'unit' => 'g', 'kcal' => 285, 'kcal_reference' => 190.0, 'protein_g' => 39.0, 'protein_reference' => 26.0, 'carb_g' => null, 'carb_reference' => null, 'fat_g' => null, 'fat_reference' => null, 'fiber_g' => null, 'fiber_reference' => null, 'photo' => null],
            ['label' => 'Sauce curry', 'quantity' => 2.0, 'unit' => 'portion', 'kcal' => 90, 'kcal_reference' => 45.2, 'protein_g' => 1.0, 'protein_reference' => 0.5, 'carb_g' => null, 'carb_reference' => null, 'fat_g' => null, 'fat_reference' => null, 'fiber_g' => null, 'fiber_reference' => null, 'photo' => null],
        ], $estimation->lignes);
        $this->assertSame(635, $estimation->kcalTotal);
        $this->assertSame([], $estimation->alimentsACompleter());
        $this->assertSame('La quantité de sauce est difficile à juger sur la photo.', $estimation->remarque);
    }

    public function test_la_table_de_reference_prime_sur_une_valeur_donnee_malgre_la_consigne(): void
    {
        $estimation = EstimationRepas::depuisDonnees(['aliments' => [['libelle' => 'Riz basmati cuit', 'quantite' => 100, 'unite' => 'g', 'kcal_reference' => 999]]], 'mention');

        $this->assertSame(130, $estimation->kcalTotal);
    }

    public function test_l_assistant_peut_compter_en_cuilleres(): void
    {
        ReferenceFood::factory()->for($this->utilisateur)->parPiece(80, '1 cs (~15g)')->create(['label' => 'Vinaigrette maison']);
        $estimation = EstimationRepas::depuisDonnees(['aliments' => [
            ['libelle' => 'Vinaigrette maison', 'quantite' => 2, 'unite' => 'cs', 'kcal_reference' => null, 'proteines_reference' => 0.1],
            ['libelle' => 'Sauce curry', 'quantite' => 2, 'unite' => 'cc', 'kcal_reference' => 12, 'proteines_reference' => 0.2],
        ]], 'mention');

        $this->assertSame(['cs', 'cc'], array_column($estimation->lignes, 'unit'));
        $this->assertSame([160, 24], array_column($estimation->lignes, 'kcal'));

        $modele = $this->simulerLeModele();
        app(EstimationRepas::class)->estimer($this->utilisateur, 'salade, vinaigrette');
        $modele->assertRequest(fn (array $requetes) => $this->assertStringContainsString('Vinaigrette maison | cc, cs, pièce ou portion = 1 cs (~15g)', $requetes[0]->prompt()));
    }

    public function test_un_aliment_absent_de_la_table_prend_sa_valeur_officielle_si_l_estimation_la_confirme(): void
    {
        ReferenceFood::factory()->for($this->utilisateur)->create(['label' => 'Morbier', 'kcal_per_100' => 340, 'protein_per_100' => null]);

        $estimation = EstimationRepas::depuisDonnees(['aliments' => [
            ['libelle' => 'Comté', 'quantite' => 100, 'unite' => 'g', 'kcal_reference' => 400, 'proteines_reference' => 26],
            ['libelle' => 'Feta', 'quantite' => 100, 'unite' => 'g', 'kcal_reference' => 120, 'proteines_reference' => 8], // trop loin : doute
            ['libelle' => 'Cheddar', 'quantite' => 1, 'unite' => 'portion', 'kcal_reference' => 400, 'proteines_reference' => 5], // valeur d'une portion
            ['libelle' => 'Morbier', 'quantite' => 100, 'unite' => 'g', 'kcal_reference' => null, 'proteines_reference' => 21], // calories de l'utilisateur
        ]], 'mention');

        $this->assertSame([413, 120, 400, 340], array_column($estimation->lignes, 'kcal'));
        $this->assertSame([27.2, 8.0, 5.0, 22.4], array_column($estimation->lignes, 'protein_g'));
        $this->assertSame([
            ['libelle' => 'Comté', 'nom' => 'Comté', 'proteines_seules' => false],
            ['libelle' => 'Morbier', 'nom' => 'Morbier', 'proteines_seules' => true],
        ], $estimation->officiels);
    }

    public function test_les_valeurs_officielles_sont_annoncees_a_l_utilisateur(): void
    {
        ReferenceFood::factory()->for($this->utilisateur)->create(['label' => 'Morbier', 'kcal_per_100' => 340, 'protein_per_100' => null]);
        Prism::fake([StructuredResponseFake::make()->withUsage(new Usage(1, 1))->withStructured(['remarque' => '', 'aliments' => [
            ['libelle' => 'Comté', 'quantite' => 100, 'unite' => 'g', 'kcal_reference' => 400, 'proteines_reference' => 26],
            ['libelle' => 'Morbier', 'quantite' => 100, 'unite' => 'g', 'kcal_reference' => null, 'proteines_reference' => 21],
        ]])]);

        Livewire::test(CreateMeal::class)
            ->fillForm(['description' => 'fromages'])
            ->callAction(TestAction::make('estimer')->schemaComponent('assistant'))
            ->assertNotified(Notification::make()->success()->persistent()->title('Estimation : 753 kcal')->body(implode("\n", [
                'Valeurs officielles (Anses, table Ciqual 2025) : Comté = « Comté » ; Morbier = « Morbier » (protéines seulement).',
                'Vérifiez les aliments et les quantités ci-dessous, retirez ou corrigez ce qui ne convient pas, puis enregistrez.',
                'Réponse générée par un modèle de langage (anthropic / modele-de-test) : elle peut contenir des erreurs, vérifiez-la.',
            ])));
    }

    public function test_une_table_officielle_illisible_ne_fait_pas_perdre_l_estimation(): void
    {
        Exceptions::fake();
        $cache = new ReflectionProperty(Ciqual::class, 'aliments');
        $cache->setValue(null, null);
        $this->app->useDatabasePath(sys_get_temp_dir().'/absent-'.uniqid());

        $estimation = EstimationRepas::depuisDonnees(['aliments' => [['libelle' => 'Comté', 'quantite' => 100, 'unite' => 'g', 'kcal_reference' => 400, 'proteines_reference' => 26]]], 'mention');

        $this->assertSame(400, $estimation->kcalTotal);
        Exceptions::assertReported(fn (RuntimeException $erreur): bool => str_contains($erreur->getMessage(), 'Table Ciqual introuvable'));
    }

    public function test_un_aliment_officiel_s_ajoute_a_un_repas_existant_sans_toucher_aux_autres(): void
    {
        $repas = Meal::factory()->for($this->utilisateur)->create(['estimated_kcal' => 130]);
        $riz = $repas->items()->create(['label' => 'Riz basmati cuit', 'quantity' => 100, 'unit' => 'g', 'kcal' => 130, 'protein_g' => 2.7]);

        Livewire::test(EditMeal::class, ['record' => $repas->id])
            ->callAction(TestAction::make('ciqual')->schemaComponent('table-officielle'), data: ['ciqual' => '9811', 'quantity' => 200])
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertSame(464, $repas->refresh()->estimated_kcal);
        $this->assertSame([$riz->id], $repas->items()->where('label', 'Riz basmati cuit')->pluck('id')->all());
        $this->assertSame(2, $repas->items()->count());
    }

    public function test_un_aliment_de_la_table_officielle_s_ajoute_au_repas_avec_ses_valeurs(): void
    {
        $formulaire = Livewire::test(CreateMeal::class)
            ->callAction(TestAction::make('ciqual')->schemaComponent('table-officielle'), data: ['ciqual' => '9811', 'quantity' => 200])
            ->assertHasNoFormErrors()
            ->assertSet('data.estimated_kcal', 334)
            ->assertSet('data.protein_g', 13.4);
        $cle = array_key_first($formulaire->get('data.items'));

        $formulaire->set("data.items.{$cle}.quantity", 100)
            ->assertSet('data.estimated_kcal', 167)
            ->call('create')
            ->assertHasNoFormErrors();

        $this->assertSame('Pâtes sèches, standard, cuites, sans sel ajouté', Meal::query()->sole()->items()->sole()->label);
    }

    public function test_les_calories_incalculables_restent_a_saisir_au_lieu_de_compter_pour_zero(): void
    {
        $estimation = EstimationRepas::depuisDonnees(['aliments' => [
            ['libelle' => 'Riz basmati cuit', 'quantite' => 1, 'unite' => 'portion', 'kcal_reference' => null], // valeur connue en g seulement
            ['libelle' => 'Poulet maison', 'quantite' => 0.04, 'unite' => 'g', 'kcal_reference' => 190], // quantité arrondie à 0
            ['libelle' => 'Pain', 'quantite' => 50, 'unite' => 'g', 'kcal_reference' => -10],
            ['libelle' => 'Eau', 'quantite' => 250, 'unite' => 'ml', 'kcal_reference' => 0], // vraie valeur nulle
        ]], 'mention');

        $this->assertSame([null, null, null, 0], array_column($estimation->lignes, 'kcal'));
        $this->assertSame(['Riz basmati cuit', 'Poulet maison', 'Pain'], $estimation->alimentsACompleter());
        $this->assertSame(0, $estimation->kcalTotal);
    }

    public function test_une_reponse_sans_aliment_est_refusee_avec_un_message_exploitable(): void
    {
        $this->expectException(EchecLlm::class);
        $this->expectExceptionMessage('aucun aliment : précisez la description ou reprenez la photo');

        EstimationRepas::depuisDonnees(['aliments' => [], 'remarque' => ''], 'mention');
    }

    public function test_l_estimation_envoie_la_description_et_les_seuls_noms_des_aliments_proches(): void
    {
        ReferenceFood::factory()->for($this->utilisateur)->create(['label' => 'Chocolat noir']);
        ReferenceFood::factory()->for($this->utilisateur)->parPiece(120, '1 pilon')->create(['label' => 'Poulet fumé']);
        $modele = $this->simulerLeModele();

        app(EstimationRepas::class)->estimer($this->utilisateur, 'riz et poulet au curry');

        $modele->assertRequest(function (array $requetes): void {
            $this->assertCount(1, $requetes);
            $prompt = $requetes[0]->prompt();
            $this->assertStringContainsString('Description : riz et poulet au curry', $prompt);
            $this->assertStringContainsString("\nPoulet fumé | pièce ou portion = 1 pilon\nRiz basmati cuit\n", $prompt."\n");
            $this->assertStringNotContainsString('Chocolat noir', $prompt);
            $this->assertStringNotContainsString('130', $prompt);
            $this->assertStringContainsString('diététicien', $requetes[0]->systemPrompts()[0]->content);
        });
        $this->assertSame(EstimationRepas::CAS_USAGE, EchangeLlm::query()->sole()->cas_usage);
    }

    public function test_parcours_cu1_estimer_retirer_un_aliment_corriger_puis_enregistrer_en_une_operation(): void
    {
        $this->simulerLeModele();

        $formulaire = Livewire::test(CreateMeal::class)
            ->fillForm(['description' => 'riz et poulet au curry'])
            ->callAction(TestAction::make('estimer')->schemaComponent('assistant'))
            ->assertNotified('Estimation : 635 kcal')
            ->assertSee('Après ce repas : il restera 1 165 kcal.');

        $lignes = $formulaire->get('data.items');
        $this->assertSame(['riz basmati cuit', 'Poulet maison', 'Sauce curry'], array_column($lignes, 'label'));

        // l'utilisateur retire la sauce : le total et le budget se recalculent
        $formulaire->set('data.items', array_filter($lignes, fn (array $ligne): bool => $ligne['label'] !== 'Sauce curry'))
            ->assertSet('data.estimated_kcal', 545)
            ->assertSee('Après ce repas : il restera 1 255 kcal.');

        // il corrige une quantité, choisit le moment et le contexte, puis enregistre
        $clePoulet = array_key_first(array_filter($formulaire->get('data.items'), fn (array $ligne): bool => $ligne['label'] === 'Poulet maison'));
        $formulaire->set("data.items.{$clePoulet}.kcal", 190)
            ->fillForm(['moment' => 'Déjeuner', 'context_tag' => 'repas amis'])
            ->call('create')
            ->assertHasNoFormErrors();

        $repas = Meal::query()->with('items')->sole();
        $this->assertSame(450, $repas->estimated_kcal);
        $this->assertSame('44.4', $repas->protein_g);
        $this->assertSame(['riz basmati cuit', 'Poulet maison'], $repas->items->pluck('label')->all());
        $this->assertSame('repas amis', $repas->context_tag);

        // un aliment pesé inconnu entre dans la table de référence (FR-23)
        $this->assertEquals(126.7, (float) ReferenceFood::query()->where('normalized_label', 'poulet maison')->value('kcal_per_100'));
    }

    /*
     * Scénario: Changer l'unité d'un aliment estimé par l'assistant
     *   Étant donné un aliment estimé en grammes par l'assistant
     *   Quand je passe aux cuillères à café
     *   Alors les calories et les protéines estimées sont converties
     *   Et des calories saisies puis vidées reprennent l'estimation convertie
     */
    public function test_changer_l_unite_d_un_aliment_estime_convertit_l_estimation(): void
    {
        $this->simulerLeModele();
        $formulaire = Livewire::test(CreateMeal::class)
            ->fillForm(['description' => 'riz et poulet au curry'])
            ->callAction(TestAction::make('estimer')->schemaComponent('assistant'));
        $ligne = 'data.items.'.array_keys($formulaire->get('data.items'))[1];

        $formulaire->set("{$ligne}.unit", 'cc')
            ->assertSet("{$ligne}.kcal", 1425)
            ->assertSet("{$ligne}.protein_g", 195.0)
            ->set("{$ligne}.kcal", 100)
            ->set("{$ligne}.kcal", null)
            ->assertSet("{$ligne}.kcal", 1425);
    }

    public function test_corriger_une_quantite_estimee_recalcule_les_calories(): void
    {
        $this->simulerLeModele();
        $formulaire = Livewire::test(CreateMeal::class)
            ->fillForm(['description' => 'riz et poulet au curry'])
            ->callAction(TestAction::make('estimer')->schemaComponent('assistant'));
        $cles = array_keys($formulaire->get('data.items'));

        $formulaire->set("data.items.{$cles[1]}.quantity", 100)
            ->assertSet("data.items.{$cles[1]}.kcal", 190)
            ->assertSet('data.estimated_kcal', 540)
            // des calories saisies à la main suivent aussi la quantité
            ->set("data.items.{$cles[1]}.kcal", 210)
            ->set("data.items.{$cles[1]}.quantity", 120)
            ->assertSet("data.items.{$cles[1]}.kcal", 252)
            // vidées, elles reprennent la valeur de l'assistant
            ->set("data.items.{$cles[1]}.kcal", null)
            ->assertSet("data.items.{$cles[1]}.kcal", 228)
            ->set("data.items.{$cles[1]}.protein_g", 10)
            ->set("data.items.{$cles[1]}.protein_g", null)
            ->assertSet("data.items.{$cles[1]}.protein_g", 31.2)
            ->assertSet('data.estimated_kcal', 578)
            // un aliment renommé garde ses calories, qui suivent la quantité
            ->set("data.items.{$cles[2]}.label", 'Sauce tomate')
            ->assertSet("data.items.{$cles[2]}.kcal", 90)
            ->set("data.items.{$cles[2]}.quantity", 4)
            ->assertSet("data.items.{$cles[2]}.kcal", 180)
            // sa valeur par défaut n'est plus celle de l'aliment précédent
            ->set("data.items.{$cles[2]}.kcal", null)
            ->assertSet("data.items.{$cles[2]}.kcal", null);
    }

    public function test_les_proteines_suivent_les_aliments_ou_restent_a_saisir(): void
    {
        $this->simulerLeModele();
        $formulaire = Livewire::test(CreateMeal::class)
            ->fillForm(['description' => 'riz et poulet au curry'])
            ->callAction(TestAction::make('estimer')->schemaComponent('assistant'))
            ->assertSet('data.protein_g', 45.4);
        $cles = array_keys($formulaire->get('data.items'));

        $formulaire->set("data.items.{$cles[1]}.quantity", 100)
            ->assertSet("data.items.{$cles[1]}.protein_g", 26.0)
            ->assertSet('data.protein_g', 32.4)
            // sans les protéines d'un aliment, inconnu des tables, un total serait faussement bas
            ->set("data.items.{$cles[1]}.label", 'Zorglub')
            ->set("data.items.{$cles[1]}.protein_g", null)
            ->assertSet('data.protein_g', null)
            ->assertSee('Protéines inconnues pour : Zorglub.')
            // un total saisi à la main est gardé
            ->set('data.protein_g', 40)
            ->set("data.items.{$cles[0]}.quantity", 100)
            ->assertSet('data.protein_g', 40)
            ->call('create')
            ->assertHasNoFormErrors();

        $this->assertSame('40.0', Meal::query()->sole()->protein_g);
        $this->assertNull(Meal::query()->sole()->items()->where('label', 'Zorglub')->value('protein_g'));
    }

    public function test_un_aliment_sans_calories_est_signale_et_doit_etre_complete_avant_l_enregistrement(): void
    {
        Prism::fake([StructuredResponseFake::make()->withStructured(['aliments' => [
            ['libelle' => 'Riz basmati cuit', 'quantite' => 1, 'unite' => 'portion', 'kcal_reference' => null],
        ], 'remarque' => ''])->withUsage(new Usage(800, 120))]);

        Livewire::test(CreateMeal::class)
            ->fillForm(['description' => 'riz'])
            ->callAction(TestAction::make('estimer')->schemaComponent('assistant'))
            ->assertNotified('Estimation incomplète : 0 kcal')
            ->call('create')
            ->assertHasFormErrors();

        $this->assertSame(0, Meal::query()->count());
    }

    public function test_la_photo_de_l_assiette_est_transmise_au_modele(): void
    {
        Storage::fake(Meal::DISQUE_PHOTOS);
        $this->simulerLeModele();

        Livewire::test(CreateMeal::class)
            ->fillForm(['photo_paths' => [UploadedFile::fake()->image('assiette.jpg')]])
            ->callAction(TestAction::make('estimer')->schemaComponent('assistant'))
            ->assertNotified('Estimation : 635 kcal');

        $this->assertSame(1, EchangeLlm::query()->sole()->nb_images);
    }

    public function test_mode_degrade_l_assistant_indisponible_est_signale_et_la_saisie_manuelle_reste_possible(): void
    {
        config(['laraskel-llm.modele' => null]);

        Livewire::test(CreateMeal::class)
            ->fillForm(['description' => 'riz et poulet au curry'])
            ->callAction(TestAction::make('estimer')->schemaComponent('assistant'))
            ->assertNotified('Estimation impossible')
            ->assertSet('data.items', [])
            ->fillForm(['estimated_kcal' => 700])
            ->call('create')
            ->assertHasNoFormErrors();

        $this->assertSame(700, Meal::query()->sole()->estimated_kcal);
    }

    public function test_sans_modele_branche_l_estimation_simulee_n_est_pas_proposee(): void
    {
        config(['laraskel-llm.fournisseur' => 'simulation']);

        Livewire::test(CreateMeal::class)
            ->fillForm(['description' => 'riz et poulet au curry'])
            ->callAction(TestAction::make('estimer')->schemaComponent('assistant'))
            ->assertNotified('Estimation impossible')
            ->assertSet('data.items', []);

        $this->assertSame(0, EchangeLlm::query()->count());
    }

    public function test_sans_description_ni_photo_l_assistant_explique_quoi_fournir(): void
    {
        Livewire::test(CreateMeal::class)
            ->callAction(TestAction::make('estimer')->schemaComponent('assistant'))
            ->assertNotified('Estimation impossible');

        $this->assertSame(0, EchangeLlm::query()->count(), 'aucun appel au modèle sans rien à estimer');
    }
}
