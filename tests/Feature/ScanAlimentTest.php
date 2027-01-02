<?php

namespace Tests\Feature;

use App\Filament\App\Resources\Meals\Pages\CreateMeal;
use App\Filament\App\Resources\ReferenceFoods\Pages\ManageReferenceFoods;
use App\Models\FoodBarcode;
use App\Models\Meal;
use App\Models\ReferenceFood;
use App\Models\User;
use App\Services\CodeProduit;
use Filament\Actions\Testing\TestAction;
use Illuminate\Http\Client\Factory;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Aliment retrouvé en scannant son emballage (FR-87). Open Food Facts est simulé :
 * aucun appel réseau.
 *
 * @feature Scan d'un produit
 */
class ScanAlimentTest extends TestCase
{
    private const NUTELLA = '3017620422003';

    private User $utilisateur;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2027-01-02 13:00');
        Http::preventStrayRequests();
        $this->utilisateur = User::factory()->create(['name' => 'Camille Secret', 'email' => 'camille@exemple.test']);
        $this->actingAs($this->utilisateur);
    }

    private function aliment(string $nom, ?string $code = null, array $valeurs = ['kcal_per_100' => 400], ?User $de = null): ReferenceFood
    {
        $aliment = ReferenceFood::factory()->for($de ?? $this->utilisateur)->create(['label' => $nom, 'kcal_per_unit' => null, 'unit_label' => null] + $valeurs);

        if ($code !== null) {
            $aliment->barcodes()->make(['code' => $code])->forceFill(['user_id' => $aliment->user_id])->save();
        }

        return $aliment;
    }

    private function produit(array $nutriments = [], array $produit = []): void
    {
        Http::fake(['world.openfoodfacts.org/*' => Http::response(['status' => 1, 'product' => $produit + [
            'product_name' => 'Hazelnut spread', 'product_name_fr' => "Pâte  à\ntartiner", 'brands' => 'Nutella, Ferrero',
            'nutriments' => $nutriments + ['energy-kcal_100g' => 539, 'proteins_100g' => 6.3, 'carbohydrates_100g' => 57.5, 'fat_100g' => 30.9, 'fiber_100g' => 0],
        ]])]);
    }

    private static function bouton(string $nom = 'scanner'): TestAction
    {
        return TestAction::make($nom)->schemaComponent('table-officielle');
    }

    /**
     * @return list<array<string, mixed>>
     */
    private static function lignes(Testable $page): array
    {
        return array_values($page->get('data.items') ?? []);
    }

    /*
     * Scénario: Les écritures d'un même numéro de produit sont reconnues
     *   Étant donné un numéro écrit sur 12, 13 ou 14 chiffres, avec des espaces, ou dans un QR code
     *   Alors Miam y reconnaît le même produit
     *   Mais un chiffre faux, un site web ou un texte ne sont pas un produit
     */
    public function test_les_ecritures_d_un_numero_sont_reconnues(): void
    {
        foreach ([self::NUTELLA, ' 3 017620 422003 ', '03017620422003', 'https://id.gs1.org/01/03017620422003/10/LOT1?17=270101', 'https://marque.test/fr/01/03017620422003'] as $texte) {
            $this->assertSame(self::NUTELLA, CodeProduit::lire($texte), $texte);
        }

        $this->assertSame('0036000291452', CodeProduit::lire('036000291452'), 'code américain à 12 chiffres');
        $this->assertSame(['96385074', '96385074'], [CodeProduit::lire('96385074'), CodeProduit::lire('00000096385074')]);

        foreach (['3017620422004', '', '123', 'https://marque.test/produit/3017620422003', 'bonjour', '0000000000000', '30176204220031234'] as $texte) {
            $this->assertNull(CodeProduit::lire($texte), $texte);
        }
    }

    /*
     * Scénario: Scanner un produit connu l'ajoute au repas
     *   Étant donné un aliment de ma table avec son code-barres
     *   Quand je le scanne en saisissant un repas, puis que j'indique la quantité
     *   Alors ses calories sont calculées et le repas s'enregistre
     *   Et aucun service extérieur n'est interrogé
     */
    public function test_un_produit_connu_s_ajoute_au_repas(): void
    {
        $aliment = $this->aliment('Biscuit du commerce', self::NUTELLA);

        $page = Livewire::test(CreateMeal::class)
            ->callAction(self::bouton(), ['code' => self::NUTELLA])
            ->assertNotified('Aliment ajouté au repas');
        $this->assertSame(['Biscuit du commerce', 'g'], [self::lignes($page)[0]['label'], self::lignes($page)[0]['unit']]);

        $cle = array_key_first($page->get('data.items'));
        $page->set("data.items.{$cle}.quantity", 50)->assertSet("data.items.{$cle}.kcal", 200)->call('create')->assertHasNoFormErrors();

        $this->assertSame($aliment->id, Meal::query()->sole()->items->sole()->reference_food_id);
        Http::assertNothingSent();
    }

    /*
     * Scénario: Un aliment connu par portion est ajouté dans cette unité
     *   Étant donné un yaourt connu seulement par pot
     *   Quand je le scanne
     *   Alors l'unité proposée est la portion
     */
    public function test_un_aliment_par_portion_garde_son_unite(): void
    {
        $this->aliment('Yaourt', self::NUTELLA, ['kcal_per_100' => null, 'kcal_per_unit' => 80, 'unit_label' => '1 pot']);

        $page = Livewire::test(CreateMeal::class)->callAction(self::bouton(), ['code' => self::NUTELLA]);

        $this->assertSame('portion', self::lignes($page)[0]['unit']);
    }

    /*
     * Scénario: Un produit inconnu est proposé d'après Open Food Facts
     *   Étant donné un code absent de ma table, connu d'Open Food Facts
     *   Quand je le scanne en saisissant un repas
     *   Alors son nom et ses valeurs sont proposés, avec leur origine, et rien n'est encore enregistré
     *   Et seul le numéro du produit a été envoyé
     *   Quand je corrige une valeur et que j'enregistre
     *   Alors l'aliment rejoint ma table avec son code, et le repas
     *   Et le scan suivant le retrouve sans interroger Open Food Facts
     */
    public function test_un_produit_inconnu_est_propose_puis_retenu(): void
    {
        $this->produit();

        $page = Livewire::test(CreateMeal::class)
            ->callAction(self::bouton(), ['code' => self::NUTELLA])
            ->assertMountedActionModalSee(['Nouveau produit', self::NUTELLA, 'Valeurs d\'Open Food Facts (licence ODbL)', 'comparez-les à l\'étiquette'])
            ->assertSchemaStateSet(['label' => 'Pâte à tartiner (Nutella)', 'kcal_per_100' => 539.0, 'protein_per_100' => 6.3, 'carb_per_100' => 57.5, 'fat_per_100' => 30.9, 'fiber_per_100' => 0.0]);
        $this->assertSame(0, ReferenceFood::query()->count());

        Http::assertSentCount(1);
        Http::assertSent(fn (Request $requete): bool => str_contains($requete->url(), '/product/'.self::NUTELLA.'.json')
            && preg_match('/camille|secret|miam/i', $requete->url().json_encode($requete->headers()).$requete->body()) === 0);

        $page->setActionData(['kcal_per_100' => 540])->callMountedAction()->assertHasNoFormErrors()->assertNotified('Produit enregistré');

        $aliment = ReferenceFood::query()->sole();
        $this->assertSame(['540.0', '0.0', $this->utilisateur->id], [$aliment->kcal_per_100, $aliment->fiber_per_100, $aliment->user_id]);
        $this->assertSame('Pâte à tartiner (Nutella)', self::lignes($page)[0]['label']);

        $page->callAction(self::bouton(), ['code' => self::NUTELLA]);
        $this->assertCount(2, self::lignes($page));
        Http::assertSentCount(1);
    }

    /*
     * Scénario: Associer un produit à un aliment que j'ai déjà
     *   Étant donné un aliment de ma table sans code, et un produit inconnu d'Open Food Facts
     *   Quand je scanne le produit et choisis cet aliment
     *   Alors le code lui est associé, sans changer ses valeurs ni créer de doublon
     */
    public function test_un_produit_s_associe_a_un_aliment_existant(): void
    {
        Http::fake(['*' => Http::response(['status' => 0], 404)]);
        $aliment = $this->aliment('Crème de noisette');

        Livewire::test(ManageReferenceFoods::class)
            ->callAction('scanner', ['code' => self::NUTELLA])
            ->assertMountedActionModalSee('Produit inconnu d\'Open Food Facts')
            ->callMountedAction()
            ->assertHasFormErrors(['label', 'kcal_per_100'])
            ->setActionData(['existant' => $aliment->id])
            ->callMountedAction()
            ->assertHasNoFormErrors()
            ->assertNotified('Produit enregistré');

        $this->assertTrue(FoodBarcode::aliment(self::NUTELLA)?->is($aliment));
        $this->assertSame(['400.0', 1], [$aliment->refresh()->kcal_per_100, ReferenceFood::query()->count()]);
    }

    /*
     * Scénario: Open Food Facts en panne n'empêche pas d'ajouter le produit
     *   Étant donné Open Food Facts injoignable, ou en erreur
     *   Quand je scanne un produit inconnu
     *   Alors un message le dit, et je peux recopier l'étiquette
     */
    public function test_open_food_facts_en_panne_laisse_saisir(): void
    {
        foreach ([Http::failedConnection(), Http::response('', 503)] as $rang => $panne) {
            Http::swap((new Factory)->preventStrayRequests());
            Http::fake(['*' => $panne]);

            Livewire::test(ManageReferenceFoods::class)
                ->callAction('scanner', ['code' => self::NUTELLA])
                ->assertMountedActionModalSee(['Open Food Facts', $rang === 0 ? 'ne répond pas' : '503', 'Recopiez les valeurs de l\'étiquette'])
                ->assertSchemaStateSet(['label' => null]);
        }
    }

    /*
     * Scénario: Les valeurs impossibles d'Open Food Facts sont écartées
     *   Étant donné un produit sans calories, mais avec son énergie en kilojoules
     *   Et des protéines impossibles et des fibres absentes
     *   Alors les calories sont converties, et les valeurs impossibles ou absentes restent vides
     */
    public function test_les_valeurs_impossibles_sont_ecartees(): void
    {
        $this->produit(['energy-kcal_100g' => null, 'energy_100g' => 418.4, 'proteins_100g' => 630, 'fiber_100g' => 'inconnu'], ['product_name_fr' => 'Nutella B-ready']);

        Livewire::test(ManageReferenceFoods::class)
            ->callAction('scanner', ['code' => self::NUTELLA])
            ->assertSchemaStateSet(['label' => 'Nutella B-ready', 'kcal_per_100' => 100.0, 'protein_per_100' => null, 'fiber_per_100' => null]);
    }

    /*
     * Scénario: Scanner depuis la table ouvre l'aliment
     *   Étant donné un aliment de ma table avec son code
     *   Quand je le scanne depuis la table de référence
     *   Alors sa fiche s'ouvre, avec ses valeurs et son code
     */
    public function test_scanner_depuis_la_table_ouvre_l_aliment(): void
    {
        $this->aliment('Biscuit du commerce', self::NUTELLA);

        Livewire::test(ManageReferenceFoods::class)
            ->callAction('scanner', ['code' => self::NUTELLA])
            ->assertSchemaStateSet(['label' => 'Biscuit du commerce', 'kcal_per_100' => '400.0', 'codes' => [self::NUTELLA]]);
    }

    /*
     * Scénario: Un code qui n'est pas un produit est refusé
     *   Étant donné le QR code d'un site web
     *   Quand je le scanne
     *   Alors un message explique ce qui est attendu, et la fenêtre reste ouverte pour recommencer
     */
    public function test_un_code_qui_n_est_pas_un_produit_est_refuse(): void
    {
        Livewire::test(ManageReferenceFoods::class)
            ->mountAction('scanner')
            ->setActionData(['code' => 'https://marque.test'])
            ->callMountedAction()
            ->assertNotified('Code non reconnu')
            ->assertActionMounted('scanner');

        Http::assertNothingSent();
    }

    /*
     * Scénario: Les codes d'un autre utilisateur ne comptent pas
     *   Étant donné une autre personne qui a déjà enregistré ce produit
     *   Quand je le scanne
     *   Alors il m'est inconnu, et je peux l'enregistrer de mon côté
     */
    public function test_les_codes_d_un_autre_sont_invisibles(): void
    {
        $sien = $this->aliment('Le sien', self::NUTELLA, de: User::factory()->create());
        $this->produit();

        Livewire::test(ManageReferenceFoods::class)
            ->callAction('scanner', ['code' => self::NUTELLA])
            ->assertMountedActionModalSee('Nouveau produit')
            ->assertMountedActionModalDontSee('Le sien')
            ->setActionData(['existant' => $sien->id])
            ->callMountedAction();
        $this->assertSame(0, FoodBarcode::query()->count(), 'un aliment d\'autrui ne peut pas être choisi');

        Livewire::test(ManageReferenceFoods::class)->callAction('scanner', ['code' => self::NUTELLA])->callMountedAction()->assertHasNoFormErrors();
        $this->assertSame(2, FoodBarcode::query()->withoutGlobalScopes()->where('code', self::NUTELLA)->count());
    }

    /*
     * Scénario: Corriger les codes d'un aliment
     *   Étant donné deux aliments, dont un avec un code
     *   Quand j'ajoute à l'autre un code faux, ou déjà pris
     *   Alors c'est refusé, et le message nomme l'aliment qui l'a
     *   Quand je remplace le code du premier, il est retenu et l'ancien oublié
     *   Et supprimer l'aliment libère son code
     */
    public function test_les_codes_d_un_aliment_se_corrigent(): void
    {
        $premier = $this->aliment('Premier', self::NUTELLA);
        $second = $this->aliment('Second');
        $modifier = fn (ReferenceFood $aliment): TestAction => TestAction::make('edit')->table($aliment);

        Livewire::test(ManageReferenceFoods::class)
            ->callAction($modifier($second), ['codes' => [self::NUTELLA, '123']])
            ->assertHasFormErrors(['codes'])
            ->assertMountedActionModalSee('est déjà celui de « Premier »');

        Livewire::test(ManageReferenceFoods::class)->callAction($modifier($premier), ['codes' => ['0 36000 29145 2']])->assertHasNoFormErrors();
        $this->assertSame(['0036000291452'], $premier->barcodes()->pluck('code')->all());

        Livewire::test(ManageReferenceFoods::class)->callAction(TestAction::make('delete')->table($premier));
        $this->assertSame(0, FoodBarcode::query()->count());
    }
}
