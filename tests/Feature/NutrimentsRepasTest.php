<?php

namespace Tests\Feature;

use App\Assistant\CorrectionRepas;
use App\Assistant\EstimationRepas;
use App\Filament\App\Resources\Meals\Pages\CreateMeal;
use App\Filament\App\Resources\Meals\Pages\EditMeal;
use App\Filament\App\Resources\Meals\Pages\ListMeals;
use App\Models\Meal;
use App\Models\MealItem;
use App\Models\ReferenceFood;
use App\Models\User;
use Filament\Actions\Testing\TestAction;
use Filament\Forms\Components\Repeater;
use Illuminate\Support\Carbon;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Prism\Prism\Facades\Prism;
use Prism\Prism\Testing\StructuredResponseFake;
use Prism\Prism\ValueObjects\Usage;
use Tests\TestCase;

/**
 * Glucides, lipides et fibres des aliments d'un repas (FR-83). Fournisseur de
 * l'assistant simulé.
 *
 * @feature Nutriments
 */
class NutrimentsRepasTest extends TestCase
{
    private User $utilisateur;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2027-01-02 13:00');
        config(['laraskel-llm.fournisseur' => 'anthropic', 'laraskel-llm.modele' => 'modele-de-test']);
        $this->utilisateur = User::factory()->create();
        $this->actingAs($this->utilisateur);
        $this->aliment('Barre maison', ['kcal_per_100' => 400, 'protein_per_100' => 10, 'carb_per_100' => 60, 'fat_per_100' => 12, 'fiber_per_100' => 5]);
    }

    /**
     * @param  array<string, mixed>  $valeurs
     */
    private function aliment(string $nom, array $valeurs): ReferenceFood
    {
        return ReferenceFood::factory()->for($this->utilisateur)->create(['label' => $nom] + $valeurs);
    }

    /**
     * @param  Testable<CreateMeal>|Testable<EditMeal>  $page
     * @return list<?float>
     */
    private static function nutriments(Testable $page, int|string $ligne = 0): array
    {
        return array_map(fn (string $champ): ?float => is_numeric($valeur = $page->get("data.items.{$ligne}.{$champ}")) ? (float) $valeur : null, ['carb_g', 'fat_g', 'fiber_g']);
    }

    /**
     * @return Testable<CreateMeal>
     */
    private static function saisir(string $nom, string $unite = 'g'): Testable
    {
        Repeater::fake();

        return Livewire::test(CreateMeal::class)->set('data.items', [['label' => $nom, 'quantity' => null, 'unit' => $unite, 'kcal' => null, 'protein_g' => null]]);
    }

    /*
     * Scénario: Les nutriments suivent la quantité et l'unité
     *   Étant donné une barre maison de ma table, avec ses glucides, lipides et fibres
     *   Quand j'en note 50 g, puis 100 g, puis l'équivalent en cuillères
     *   Alors ses nutriments sont recalculés à chaque fois et affichés, sans rien saisir de plus
     *   Et ils sont enregistrés avec le repas
     */
    public function test_les_nutriments_suivent_la_quantite_et_l_unite(): void
    {
        $page = self::saisir('Barre maison')->set('data.items.0.quantity', 50);
        $this->assertSame([30.0, 6.0, 2.5], self::nutriments($page));
        $page->assertSee('Glucides 30 g · Lipides 6 g · Fibres 2,5 g');

        $page->set('data.items.0.quantity', 100);
        $this->assertSame([60.0, 12.0, 5.0], self::nutriments($page));

        $page->set('data.items.0.unit', 'cs');
        $this->assertSame([900.0, 180.0, 75.0], self::nutriments($page), '100 cuillères de 15 g');

        $page->set('data.items.0.unit', 'g')->call('create')->assertHasNoFormErrors();
        $this->assertSame(['60.0', '12.0', '5.0'], array_values(MealItem::query()->sole()->only(['carb_g', 'fat_g', 'fiber_g'])));
    }

    /*
     * Scénario: Un aliment renommé ne garde pas les nutriments du précédent
     *   Étant donné une barre maison de 50 g
     *   Quand je la renomme en un aliment que Miam ne connaît pas
     *   Alors ses glucides, lipides et fibres deviennent inconnus
     *   Quand je la renomme en feta
     *   Alors ils viennent de la table officielle, qui est citée
     */
    public function test_un_aliment_renomme_change_de_nutriments(): void
    {
        $page = self::saisir('Barre maison')->set('data.items.0.quantity', 50)->set('data.items.0.label', 'Zorglub');
        $this->assertSame([null, null, null], self::nutriments($page));
        $page->assertSee('Glucides, lipides et fibres inconnus');

        $page->set('data.items.0.label', 'Feta');
        $this->assertNotNull(self::nutriments($page)[1]);
        $page->assertSee('(table officielle)');
    }

    /*
     * Scénario: Une valeur inconnue est nommée, pas comptée pour zéro
     *   Étant donné une barre complète et un gâteau dont je ne connais que les glucides et les lipides
     *   Quand je note les deux dans un repas
     *   Alors le total des fibres est donné comme un minimum et le gâteau est nommé
     *   Et la liste des repas montre les mêmes totaux
     */
    public function test_une_valeur_inconnue_est_nommee(): void
    {
        $repas = Meal::factory()->for($this->utilisateur)->create();
        $repas->items()->createMany([
            ['label' => 'Barre maison', 'quantity' => 50, 'unit' => 'g', 'kcal' => 200, 'carb_g' => 30, 'fat_g' => 6, 'fiber_g' => 2.5],
            ['label' => 'Gâteau de fête', 'quantity' => 1, 'unit' => 'portion', 'kcal' => 300, 'carb_g' => 40, 'fat_g' => 12],
        ]);

        Livewire::test(EditMeal::class, ['record' => $repas->id])
            ->assertSee('Glucides 70 g · Lipides 18 g · Fibres ≥ 2,5 g')
            ->assertSee('Valeurs inconnues, non comptées : Gâteau de fête (fibres).');
        Livewire::test(ListMeals::class)->assertSee('Glucides 70 g · Lipides 18 g · Fibres ≥ 2,5 g');
    }

    /*
     * Scénario: Corriger un ancien repas
     *   Étant donné un repas enregistré avant le suivi des nutriments
     *   Quand je l'enregistre sans rien changer
     *   Alors ses nutriments restent inconnus et rien d'autre ne change
     *   Quand je corrige la quantité d'un aliment
     *   Alors ses glucides, lipides et fibres sont calculés
     */
    public function test_un_ancien_repas_se_corrige_sans_perte(): void
    {
        Repeater::fake();
        $repas = Meal::factory()->for($this->utilisateur)->create(['estimated_kcal' => 210]);
        $ligne = $repas->items()->create(['label' => 'Barre maison', 'quantity' => 50, 'unit' => 'g', 'kcal' => 210, 'protein_g' => 7]);

        Livewire::test(EditMeal::class, ['record' => $repas->id])->call('save')->assertHasNoFormErrors();
        $this->assertSame([210, '7.0', null], array_values($ligne->refresh()->only(['kcal', 'protein_g', 'carb_g'])));

        $page = Livewire::test(EditMeal::class, ['record' => $repas->id]);
        $page->set('data.items.'.array_key_first($page->get('data.items')).'.quantity', 100)->call('save')->assertHasNoFormErrors();
        $this->assertSame([420, '14.0', '60.0'], array_values($ligne->refresh()->only(['kcal', 'protein_g', 'carb_g'])));
    }

    /*
     * Scénario: Un aliment de la table officielle arrive avec tous ses nutriments
     *   Étant donné un repas vide
     *   Quand j'y ajoute 200 g de pâtes depuis la table officielle
     *   Alors leurs glucides, lipides et fibres sont ceux de la table pour 200 g
     */
    public function test_un_aliment_officiel_arrive_avec_ses_nutriments(): void
    {
        $page = Livewire::test(CreateMeal::class)
            ->callAction(TestAction::make('ciqual')->schemaComponent('table-officielle'), data: ['ciqual' => '9811', 'quantity' => 200]);

        $this->assertSame([62.8, 2.2, 4.4], self::nutriments($page, array_key_first($page->get('data.items'))));
    }

    /*
     * Scénario: L'assistant estime aussi les nutriments
     *   Étant donné une barre de ma table et deux aliments inconnus
     *   Quand l'assistant estime le repas
     *   Alors la barre garde les valeurs de ma table, malgré celles de l'assistant
     *   Et le premier aliment inconnu prend celles de l'assistant
     *   Mais celles du second, incompatibles avec ses calories, sont écartées
     */
    public function test_l_assistant_estime_les_nutriments_sans_primer_sur_la_table(): void
    {
        $aliment = fn (string $nom, ?int $kcal, int $glucides): array => ['libelle' => $nom, 'quantite' => 200, 'unite' => 'g', 'kcal_reference' => $kcal, 'proteines_reference' => 2, 'glucides_reference' => $glucides, 'lipides_reference' => 1, 'fibres_reference' => 1, 'photo' => null];

        $lignes = EstimationRepas::depuisDonnees(['aliments' => [$aliment('Barre maison', null, 10), $aliment('Zorglub sucré', 100, 20), $aliment('Zorglub léger', 20, 50)]], 'mention')->lignes;

        $this->assertSame([120.0, 40.0, null], array_column($lignes, 'carb_g'));
        $this->assertSame([10.0, 2.0, null], array_column($lignes, 'fiber_g'));
        $this->assertSame([800, 200, 40], array_column($lignes, 'kcal'));
    }

    /*
     * Scénario: Corriger un nutriment en le disant à l'assistant
     *   Étant donné un repas avec 50 g de barre maison
     *   Quand je dis que l'étiquette annonce 8 g de fibres pour 100 g
     *   Alors la ligne compte 4 g de fibres, le reste ne change pas et la modification est affichée
     *   Quand je dis avoir mangé le double
     *   Alors tous ses nutriments doublent
     */
    public function test_un_nutriment_se_corrige_dans_la_discussion(): void
    {
        $lignes = ['a' => ['label' => 'Barre maison', 'quantity' => 50, 'unit' => 'g', 'kcal' => 200, 'protein_g' => 5.0, 'carb_g' => 30.0, 'fat_g' => 6.0, 'fiber_g' => 2.5]];
        $vide = ['action' => 'modifier', 'ligne' => 1, 'valeur_de_l_utilisateur' => false];

        $correction = CorrectionRepas::appliquer($lignes, ['reponse' => 'Noté.', 'modifications' => [['fibres_reference' => 8, 'valeur_de_l_utilisateur' => true] + $vide]], 'mention');
        $this->assertSame([200, 30.0, 4.0], [$correction->lignes['a']['kcal'], $correction->lignes['a']['carb_g'], $correction->lignes['a']['fiber_g']]);
        $this->assertStringContainsString('fibres 4 g', $correction->changements[0]);

        $correction = CorrectionRepas::appliquer($correction->lignes, ['reponse' => 'Noté.', 'modifications' => [['quantite' => 100] + $vide]], 'mention');
        $this->assertSame([400, 60.0, 12.0, 8.0], array_values(array_intersect_key($correction->lignes['a'], array_flip(['kcal', 'carb_g', 'fat_g', 'fiber_g']))));
    }

    /*
     * Scénario: Ma table apprend les nutriments de mes repas
     *   Étant donné un plat absent de ma table, que l'assistant vient d'estimer
     *   Quand j'enregistre le repas
     *   Alors le plat entre dans ma table avec ses glucides, lipides et fibres
     *   Mais les valeurs proposées d'après un aliment au nom approchant n'y entrent pas
     */
    public function test_la_table_apprend_les_nutriments_sauf_approchants(): void
    {
        Prism::fake([StructuredResponseFake::make()->withUsage(new Usage(1, 1))->withStructured(['remarque' => '', 'aliments' => [
            ['libelle' => 'Zorglub sucré', 'quantite' => 200, 'unite' => 'g', 'kcal_reference' => 100, 'proteines_reference' => 2, 'glucides_reference' => 20, 'lipides_reference' => 1, 'fibres_reference' => 1.5, 'photo' => null],
        ]])]);

        Livewire::test(CreateMeal::class)
            ->set('data.description', 'zorglub sucré')
            ->callAction(TestAction::make('estimer')->schemaComponent('assistant'))
            ->call('create')->assertHasNoFormErrors();

        $this->assertSame(['20.0', '1.0', '1.5'], array_values((array) ReferenceFood::duLibelle('Zorglub sucré')?->only(['carb_per_100', 'fat_per_100', 'fiber_per_100'])));

        $page = self::saisir('Barre maison aux noix')->set('data.items.0.quantity', 100)->set('data.items.0.kcal', 450);
        $this->assertSame([60.0, 12.0, 5.0], self::nutriments($page));
        $page->assertSee('« Barre maison » (votre table)')->call('create')->assertHasNoFormErrors();

        $apprise = ReferenceFood::duLibelle('Barre maison aux noix');
        $this->assertSame(['450.0', null, null], [$apprise?->kcal_per_100, $apprise?->carb_per_100, $apprise?->fiber_per_100]);
    }
}
