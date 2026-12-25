<?php

namespace Tests\Feature;

use App\Assistant\EstimationRepas;
use App\Filament\App\Resources\Meals\Pages\CreateMeal;
use App\Models\Goal;
use App\Models\Meal;
use App\Models\ReferenceFood;
use App\Models\User;
use Filament\Actions\Testing\TestAction;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Laraskel\Llm\EchecLlm;
use Laraskel\Llm\Models\EchangeLlm;
use Livewire\Livewire;
use Prism\Prism\Facades\Prism;
use Prism\Prism\Testing\PrismFake;
use Prism\Prism\Testing\StructuredResponseFake;
use Prism\Prism\ValueObjects\Usage;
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
        $riz = new ReferenceFood(['label' => 'Riz basmati cuit', 'kcal_per_100' => 130]);
        $riz->user_id = $this->utilisateur->id;
        $riz->save();
        $this->actingAs($this->utilisateur);
    }

    /**
     * Réponse du modèle : riz (connu de la table, 130 kcal/100 g), poulet
     * (inconnu), sauce en unité non reconnue, ligne sans libellé.
     *
     * @return array<string, mixed>
     */
    private function reponseDuModele(): array
    {
        return [
            'aliments' => [
                ['libelle' => 'riz basmati cuit', 'quantite' => 200, 'unite' => 'g', 'kcal' => 300],
                ['libelle' => 'Poulet rôti', 'quantite' => 150, 'unite' => 'g', 'kcal' => 285],
                ['libelle' => 'Sauce curry', 'quantite' => 0, 'unite' => 'cuillère', 'kcal' => 90.4],
                ['libelle' => '  ', 'quantite' => 10, 'unite' => 'g', 'kcal' => 50],
            ],
            'kcal_total' => 675,
            'remarque' => 'La quantité de sauce est difficile à juger sur la photo.',
        ];
    }

    private function simulerLeModele(): PrismFake
    {
        return Prism::fake([StructuredResponseFake::make()->withStructured($this->reponseDuModele())->withUsage(new Usage(800, 120))]);
    }

    public function test_la_reponse_du_modele_devient_des_lignes_de_repas_et_la_table_de_reference_prime(): void
    {
        $estimation = EstimationRepas::depuisDonnees($this->reponseDuModele(), 'mention');

        $this->assertSame([
            // 200 g × 130 kcal/100 g de la table de référence, au lieu des 300 estimées
            ['label' => 'riz basmati cuit', 'quantity' => 200.0, 'unit' => 'g', 'kcal' => 260],
            ['label' => 'Poulet rôti', 'quantity' => 150.0, 'unit' => 'g', 'kcal' => 285],
            ['label' => 'Sauce curry', 'quantity' => null, 'unit' => 'portion', 'kcal' => 90],
        ], $estimation->lignes);
        $this->assertSame(635, $estimation->kcalTotal, 'somme des lignes, pas le total annoncé');
        $this->assertSame('La quantité de sauce est difficile à juger sur la photo.', $estimation->remarque);
    }

    public function test_les_valeurs_hors_bornes_sont_omises_ou_ramenees_a_zero(): void
    {
        $estimation = EstimationRepas::depuisDonnees(['aliments' => [
            // arrondie à 0 : omise, sans annuler les calories par la table de référence
            ['libelle' => 'Riz basmati cuit', 'quantite' => 0.04, 'unite' => 'g', 'kcal' => 5],
            ['libelle' => 'Poulet rôti', 'quantite' => -3, 'unite' => 'g', 'kcal' => -10],
        ]], 'mention');

        $this->assertSame([[null, 5], [null, 0]], array_map(fn (array $ligne): array => [$ligne['quantity'], $ligne['kcal']], $estimation->lignes));
        $this->assertSame(0, EstimationRepas::depuisDonnees(['aliments' => [], 'kcal_total' => -200], 'mention')->kcalTotal);
    }

    public function test_une_reponse_sans_aliment_ni_total_est_refusee_avec_un_message_exploitable(): void
    {
        $this->expectException(EchecLlm::class);
        $this->expectExceptionMessage('aucun aliment : précisez la description ou reprenez la photo');

        EstimationRepas::depuisDonnees(['aliments' => [], 'remarque' => ''], 'mention');
    }

    public function test_sans_aliment_detaille_le_total_annonce_est_repris(): void
    {
        $this->assertSame(450, EstimationRepas::depuisDonnees(['aliments' => [], 'kcal_total' => 450.2], 'mention')->kcalTotal);
    }

    public function test_l_estimation_envoie_la_description_et_la_table_de_reference_au_modele(): void
    {
        $modele = $this->simulerLeModele();

        app(EstimationRepas::class)->estimer($this->utilisateur, 'riz et poulet au curry', null);

        $modele->assertRequest(function (array $requetes): void {
            $this->assertCount(1, $requetes);
            $prompt = $requetes[0]->prompt();
            $this->assertStringContainsString('Description : riz et poulet au curry', $prompt);
            $this->assertStringContainsString('"aliment":"Riz basmati cuit","kcal_pour_100":130', $prompt);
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
        $this->assertSame(['riz basmati cuit', 'Poulet rôti', 'Sauce curry'], array_column($lignes, 'label'));

        // l'utilisateur retire la sauce : le total et le budget se recalculent
        $formulaire->set('data.items', array_filter($lignes, fn (array $ligne): bool => $ligne['label'] !== 'Sauce curry'))
            ->assertSet('data.estimated_kcal', 545)
            ->assertSee('Après ce repas : il restera 1 255 kcal.');

        // il corrige une quantité, choisit le moment et le contexte, puis enregistre
        $clePoulet = array_key_first(array_filter($formulaire->get('data.items'), fn (array $ligne): bool => $ligne['label'] === 'Poulet rôti'));
        $formulaire->set("data.items.{$clePoulet}.kcal", 190)
            ->fillForm(['moment' => 'Déjeuner', 'context_tag' => 'repas amis'])
            ->call('create')
            ->assertHasNoFormErrors();

        $repas = Meal::query()->with('items')->sole();
        $this->assertSame(450, $repas->estimated_kcal);
        $this->assertSame(['riz basmati cuit', 'Poulet rôti'], $repas->items->pluck('label')->all());
        $this->assertSame('repas amis', $repas->context_tag);

        // un aliment pesé inconnu entre dans la table de référence (FR-23)
        $this->assertEquals(126.7, (float) ReferenceFood::query()->where('normalized_label', 'poulet rôti')->value('kcal_per_100'));
    }

    public function test_la_photo_de_l_assiette_est_transmise_au_modele(): void
    {
        Storage::fake(Meal::DISQUE_PHOTOS);
        $this->simulerLeModele();

        Livewire::test(CreateMeal::class)
            ->fillForm(['photo_path' => UploadedFile::fake()->image('assiette.jpg')])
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
