<?php

namespace Tests\Feature;

use App\Filament\App\Resources\Meals\MealResource;
use App\Filament\App\Resources\Meals\Pages\CreateMeal;
use App\Filament\App\Resources\Meals\Pages\EditMeal;
use App\Filament\App\Resources\Meals\Pages\ListMeals;
use App\Filament\App\Resources\Meals\Schemas\MealForm;
use App\Models\Goal;
use App\Models\Meal;
use App\Models\MealItem;
use App\Models\ReferenceFood;
use App\Models\User;
use App\Services\MealRecorder;
use Carbon\CarbonImmutable;
use DateTimeInterface;
use Filament\Actions\Testing\TestAction;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\TextInput;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Laraskel\Charts\Widgets\Graphique;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Journal alimentaire (FR-17 à FR-20), apprentissage de la table de référence
 * à l'enregistrement (FR-23), rafraîchissement (FR-32), isolation (FR-5).
 *
 * @feature Repas
 */
class RepasTest extends TestCase
{
    private User $utilisateur;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-12-03 13:00');
        Storage::fake(Meal::DISQUE_PHOTOS);

        $this->utilisateur = User::factory()->avecTableReference()->create();
        Goal::factory()->for($this->utilisateur)->create(['effective_from' => '2026-11-01', 'daily_calorie_budget' => 1800]);
        $this->actingAs($this->utilisateur);
    }

    /*
     * Scénario: Enregistrer un repas sans aller en bas du formulaire
     *   Étant donné un repas déjà enregistré
     *   Quand l'utilisateur le corrige, ou en saisit un nouveau
     *   Alors les boutons du formulaire suivent l'écran pendant le défilement
     */
    public function test_les_boutons_du_formulaire_de_repas_restent_a_l_ecran(): void
    {
        $repas = Meal::factory()->for($this->utilisateur)->create();

        foreach ([MealResource::getUrl('create'), MealResource::getUrl('edit', ['record' => $repas])] as $page) {
            $this->get($page)->assertOk()->assertSee('fi-sticky', false);
        }
    }

    public function test_un_repas_saisi_en_global_est_enregistre_pour_l_utilisateur(): void
    {
        $this->get('/app/repas')->assertOk()->assertSee('Repas');

        Livewire::test(CreateMeal::class)
            ->assertSchemaStateSet(['moment' => 'Déjeuner'])
            ->fillForm(['estimated_kcal' => 650, 'protein_g' => 28.5, 'context_tag' => 'repas amis', 'description' => 'Pizza'])
            ->call('create')
            ->assertHasNoFormErrors();

        $repas = Meal::sole();
        $this->assertSame($this->utilisateur->id, $repas->user_id);
        $this->assertSame('Déjeuner', $repas->moment);
        $this->assertSame(650, $repas->estimated_kcal);
        $this->assertSame('28.5', $repas->protein_g);
        $this->assertSame('repas amis', $repas->context_tag);
        $this->assertSame('2026-12-03 13:00', $repas->eaten_at->format('Y-m-d H:i'));
    }

    public function test_le_total_suit_les_aliments_et_la_table_apprend_les_quantites_precises(): void
    {
        $repeteur = Repeater::fake();

        Livewire::test(CreateMeal::class)
            ->fillForm([
                'moment' => 'Dîner',
                'estimated_kcal' => 1,
                'items' => [
                    ['label' => 'Quiche aux poireaux', 'quantity' => 150, 'unit' => 'g', 'kcal' => 390],
                    ['label' => 'Salade verte', 'quantity' => null, 'unit' => null, 'kcal' => 40],
                ],
            ])
            ->call('create')
            ->assertHasNoFormErrors();

        $repeteur();
        $repas = Meal::sole();
        $this->assertSame(430, $repas->estimated_kcal);
        $this->assertSame(2, $repas->items()->count());
        $this->assertSame('260.0', ReferenceFood::query()->where('label', 'Quiche aux poireaux')->value('kcal_per_100'));
        $this->assertNull(ReferenceFood::query()->where('label', 'Salade verte')->first());
    }

    /**
     * FR-24 : une même mesure ne compte qu'une fois ; corriger la note d'un repas
     * ne réapprend pas ses lignes, modifier une ligne l'apprend.
     */
    public function test_corriger_un_repas_n_apprend_que_des_lignes_ajoutees_ou_modifiees(): void
    {
        $repas = Meal::factory()->for($this->utilisateur)->create(['estimated_kcal' => 240]);
        MealItem::factory()->for($repas)->create(['label' => 'Banane', 'quantity' => 120, 'unit' => 'g', 'kcal' => 240]);
        // Banane : 89 kcal/100 g ; la ligne en donne 200 : moyenne 144,5
        MealRecorder::finaliser($repas);
        $banane = fn (): ?string => ReferenceFood::query()->where('label', 'Banane')->value('kcal_per_100');
        $this->assertSame('144.5', $banane());

        foreach (['une note', 'une autre note'] as $note) {
            Livewire::test(EditMeal::class, ['record' => $repas->getRouteKey()])
                ->fillForm(['note' => $note])
                ->call('save')
                ->assertHasNoFormErrors();
        }

        $this->assertSame('144.5', $banane(), 'la même ligne ne doit pas être réapprise');

        $formulaire = Livewire::test(EditMeal::class, ['record' => $repas->getRouteKey()]);
        $cle = array_key_first($formulaire->get('data.items'));
        // 120 g pour 120 kcal = 100 kcal/100 g, écart de 30,8 % : moyenne 122,3
        $formulaire->set("data.items.{$cle}.kcal", 120)->call('save')->assertHasNoFormErrors();

        $this->assertSame('122.3', $banane());
    }

    public function test_une_valeur_ecartee_de_la_table_est_signalee_et_le_repas_enregistre(): void
    {
        Repeater::fake();

        Livewire::test(CreateMeal::class)
            ->fillForm([
                'estimated_kcal' => 1,
                'items' => [['label' => 'Gâteau maison', 'quantity' => 0.5, 'unit' => 'g', 'kcal' => 450]],
            ])
            ->call('create')
            ->assertHasNoFormErrors()
            ->assertNotified('Calories non retenues pour la table de référence');

        $this->assertSame(450, Meal::sole()->estimated_kcal);
        $this->assertNull(ReferenceFood::query()->where('label', 'Gâteau maison')->first());
    }

    public function test_le_total_est_en_lecture_seule_quand_les_aliments_sont_detailles(): void
    {
        Repeater::fake();

        Livewire::test(CreateMeal::class)
            ->assertFormFieldExists('estimated_kcal', fn (TextInput $champ): bool => ! $champ->isReadOnly())
            ->fillForm(['items' => [['label' => 'Pomme', 'quantity' => null, 'unit' => null, 'kcal' => 80]]])
            ->assertFormFieldReadOnly('estimated_kcal')
            ->assertSee('Somme des aliments détaillés');
    }

    public function test_les_calories_d_un_aliment_connu_sont_deduites_de_la_quantite(): void
    {
        $this->assertSame(178, ReferenceFood::caloriesPour('banane', 200, 'g'));
        $this->assertSame(250, ReferenceFood::caloriesPour('Yaourt Oikos', 2, 'pièce'));
        $this->assertNull(ReferenceFood::caloriesPour('Yaourt Oikos', 150, 'g'), 'pas de valeur pour 100 g');
        $this->assertNull(ReferenceFood::caloriesPour('Plat inconnu', 100, 'g'));
    }

    public function test_une_cuillere_se_calcule_d_apres_la_portion_ou_le_volume(): void
    {
        $this->assertSame(80, ReferenceFood::caloriesPour('Vinaigrette', 1, 'cs'), 'portion de référence : 1 cs');
        $this->assertSame(90, ReferenceFood::caloriesPour('Miel', 1, 'cs'), '3 cc de 30 kcal, et non 15 ml à 300 kcal/100 g');
        $this->assertSame(270, ReferenceFood::caloriesPour("Huile d'olive", 2, 'cs'), '30 ml à 900 kcal/100 ml');
        $this->assertSame(45, ReferenceFood::caloriesPour("Huile d'olive", 1, 'cc'));
        $this->assertNull(ReferenceFood::caloriesPour('Yaourt Oikos', 1, 'cs'), 'un pot ne dit rien d\'une cuillère');
    }

    public function test_un_aliment_se_saisit_en_cuilleres(): void
    {
        Repeater::fake();
        $formulaire = Livewire::test(CreateMeal::class)
            ->set('data.items', [['label' => 'Nutella', 'quantity' => null, 'unit' => 'g', 'kcal' => null, 'protein_g' => null]])
            ->set('data.items.0.unit', 'cs')
            ->set('data.items.0.quantity', 2);
        $this->assertLigne($formulaire, ['kcal' => 240, 'protein_g' => 2.4]);

        $formulaire->set('data.items.0.unit', 'cc');
        $this->assertLigne($formulaire, ['kcal' => 80, 'protein_g' => 0.8]);

        $formulaire->fillForm(['moment' => 'Goûter'])->call('create')->assertHasNoFormErrors();
        $this->assertSame('cc', Meal::query()->with('items')->sole()->items->sole()->unit);
    }

    /**
     * @param  array<string, mixed>  $attendu
     */
    private function assertLigne(Testable $formulaire, array $attendu): void
    {
        $this->assertEquals($attendu, array_intersect_key($formulaire->get('data.items.0'), $attendu));
    }

    public function test_la_saisie_d_un_aliment_remplit_et_recalcule_calories_et_proteines(): void
    {
        Repeater::fake();
        $formulaire = Livewire::test(CreateMeal::class)
            ->set('data.items', [['label' => null, 'quantity' => null, 'unit' => 'g', 'kcal' => null, 'protein_g' => null]])
            ->set('data.items.0.label', 'banane')
            ->set('data.items.0.quantity', 100);
        $this->assertLigne($formulaire, ['kcal' => 89, 'protein_g' => 1.1]);
        $formulaire->assertSee('« Banane » (votre table)');

        $formulaire->set('data.items.0.quantity', 200);
        $this->assertLigne($formulaire, ['kcal' => 178, 'protein_g' => 2.2]);

        // autre aliment, inconnu : les valeurs du précédent ne restent pas
        $formulaire->set('data.items.0.label', 'Zorglub');
        $this->assertLigne($formulaire, ['kcal' => null, 'protein_g' => null]);

        // nom approchant : protéines proposées et leur source affichée, calories à saisir
        $formulaire->set('data.items.0.label', 'riz blanc');
        $this->assertLigne($formulaire, ['kcal' => null, 'protein_g' => 6.6]);
        $formulaire->assertSee('« Riz blanc cuit » (votre table)');
    }

    /*
     * Scénario: Choisir un aliment connu seulement par portion
     *   Étant donné un biscuit dont ma table ne connaît que les calories par portion
     *   Et un sirop dont ma table ne connaît que les calories par cuillère à soupe
     *   Quand je choisis l'un d'eux avant d'indiquer la quantité
     *   Alors l'unité devient la portion pour le biscuit, la cuillère à soupe pour le sirop
     *   Et les calories sont calculées dès que j'indique la quantité
     */
    public function test_un_aliment_connu_seulement_par_portion_regle_l_unite_et_les_calories(): void
    {
        ReferenceFood::factory()->for($this->utilisateur)->parPiece(50, '1 biscuit')->create(['label' => 'Biscuit maison']);
        ReferenceFood::factory()->for($this->utilisateur)->parPiece(40, '1 cs (~15g)')->create(['label' => 'Sirop maison']);

        foreach (['Biscuit maison' => ['portion', 150], 'Sirop maison' => ['cs', 120]] as $libelle => [$unite, $kcal]) {
            Livewire::test(CreateMeal::class)
                ->set('data.items', [['label' => null, 'quantity' => null, 'unit' => 'g', 'kcal' => null, 'protein_g' => null]])
                ->set('data.items.0.label', $libelle)
                ->assertSet('data.items.0.unit', $unite)
                ->set('data.items.0.quantity', 3)
                ->assertSet('data.items.0.kcal', $kcal)
                ->assertSet('data.estimated_kcal', $kcal);
        }
    }

    /*
     * Scénario: Garder les grammes pour un aliment connu pour 100 g
     *   Étant donné un aliment dont ma table connaît les calories pour 100 g et par portion
     *   Quand je le choisis avant d'indiquer la quantité
     *   Alors l'unité reste le gramme
     */
    public function test_un_aliment_connu_pour_100_g_garde_les_grammes(): void
    {
        ReferenceFood::factory()->for($this->utilisateur)->parPiece(50, '1 biscuit')->create(['label' => 'Biscuit maison', 'kcal_per_100' => 450]);

        Livewire::test(CreateMeal::class)
            ->set('data.items', [['label' => null, 'quantity' => null, 'unit' => 'g', 'kcal' => null, 'protein_g' => null]])
            ->set('data.items.0.label', 'Biscuit maison')
            ->assertSet('data.items.0.unit', 'g');
    }

    /*
     * Scénario: Être averti que l'unité ne permet pas de calculer les calories
     *   Étant donné un biscuit dont ma table ne connaît que les calories par portion
     *   Et une quantité déjà indiquée en grammes
     *   Quand je choisis ce biscuit
     *   Alors l'unité et la quantité que j'ai saisies sont gardées
     *   Et un message m'invite à changer d'unité ou à saisir les calories
     *   Quand je passe à la pièce
     *   Alors les calories sont calculées et le message disparaît
     */
    public function test_une_unite_sans_valeur_connue_est_signalee(): void
    {
        ReferenceFood::factory()->for($this->utilisateur)->parPiece(50, '1 biscuit')->create(['label' => 'Biscuit maison']);

        Livewire::test(CreateMeal::class)
            ->set('data.items', [['label' => null, 'quantity' => 2, 'unit' => 'g', 'kcal' => null, 'protein_g' => null]])
            ->set('data.items.0.label', 'Biscuit maison')
            ->assertSet('data.items.0.unit', 'g')
            ->assertSet('data.items.0.quantity', 2)
            ->assertSet('data.items.0.kcal', null)
            ->assertSee('Pas de valeur pour 100 g dans votre table')
            ->set('data.items.0.unit', 'pièce')
            ->assertSet('data.items.0.kcal', 100)
            ->assertDontSee('Pas de valeur');
    }

    /*
     * Scénario: Être averti qu'un aliment connu pour 100 g ne se calcule pas par portion
     *   Étant donné un aliment dont ma table ne connaît que les calories pour 100 g
     *   Quand j'en indique une portion
     *   Alors un message m'invite à saisir en grammes ou à saisir les calories
     */
    public function test_une_portion_sans_valeur_connue_est_signalee(): void
    {
        ReferenceFood::factory()->for($this->utilisateur)->create(['label' => 'Gratin maison', 'kcal_per_100' => 150]);

        Livewire::test(CreateMeal::class)
            ->set('data.items', [['label' => 'Gratin maison', 'quantity' => null, 'unit' => 'portion', 'kcal' => null, 'protein_g' => null]])
            ->set('data.items.0.quantity', 1)
            ->assertSet('data.items.0.kcal', null)
            ->assertSee('Pas de valeur par portion dans votre table');
    }

    public function test_une_valeur_saisie_suit_la_quantite_et_se_vide_pour_retrouver_celle_de_la_table(): void
    {
        Repeater::fake();
        $formulaire = Livewire::test(CreateMeal::class)
            ->set('data.items', [['label' => 'Banane', 'quantity' => null, 'unit' => 'g', 'kcal' => null, 'protein_g' => null]])
            ->set('data.items.0.quantity', 100)
            ->set('data.items.0.kcal', 95)
            ->set('data.items.0.protein_g', 1.5)
            ->set('data.items.0.quantity', 200);
        $this->assertLigne($formulaire, ['kcal' => 190, 'protein_g' => 3.0]);

        // effacer la quantité avant de la retaper ne fait pas perdre la proportion
        $formulaire->set('data.items.0.quantity', null)->set('data.items.0.quantity', 50);
        $this->assertLigne($formulaire, ['kcal' => 48, 'protein_g' => 0.8]);

        $formulaire->set('data.items.0.quantity', 200)->assertDontSee('(votre table)')->set('data.items.0.kcal', null);
        $this->assertLigne($formulaire, ['kcal' => 178, 'protein_g' => 3.0]);
        $formulaire->set('data.items.0.protein_g', null)->assertSee('« Banane » (votre table)')->assertSet('data.estimated_kcal', 178);
        $this->assertLigne($formulaire, ['kcal' => 178, 'protein_g' => 2.2]);
    }

    public function test_apres_un_changement_d_unite_la_valeur_saisie_vaut_pour_la_nouvelle_quantite(): void
    {
        Repeater::fake();
        $formulaire = Livewire::test(CreateMeal::class)
            ->set('data.items', [['label' => 'Zorglub', 'quantity' => 200, 'unit' => 'g', 'kcal' => 300, 'protein_g' => 10]])
            ->set('data.items.0.unit', 'portion')
            ->set('data.items.0.quantity', 1);
        $this->assertLigne($formulaire, ['kcal' => 300, 'protein_g' => 10]);

        $formulaire->set('data.items.0.quantity', 2);
        $this->assertLigne($formulaire, ['kcal' => 600, 'protein_g' => 20]);
    }

    public function test_une_valeur_saisie_apres_un_changement_d_unite_suit_la_quantite(): void
    {
        Repeater::fake();
        $formulaire = Livewire::test(CreateMeal::class)
            ->set('data.items', [['label' => 'Zorglub', 'quantity' => null, 'unit' => 'g', 'kcal' => null, 'protein_g' => 10]])
            ->set('data.items.0.quantity', 2)
            ->set('data.items.0.unit', 'pièce')
            ->set('data.items.0.kcal', 160)
            ->set('data.items.0.quantity', 3);
        // les protéines, non ressaisies, valent encore pour la nouvelle quantité
        $this->assertLigne($formulaire, ['kcal' => 240, 'protein_g' => 10]);

        $formulaire->set('data.items.0.quantity', 6);
        $this->assertLigne($formulaire, ['kcal' => 480, 'protein_g' => 20]);
    }

    /*
     * Scénario: Changer l'unité d'un aliment dans un repas enregistré
     *   Étant donné un repas enregistré avec un aliment de ma table et un aliment inconnu, en cuillères à soupe
     *   Quand je passe chacun en cuillères à café, sans toucher à la quantité
     *   Alors les calories et les protéines sont divisées par trois, et le total suit
     */
    public function test_changer_l_unite_dans_un_repas_enregistre_recalcule_calories_et_proteines(): void
    {
        $repas = Meal::factory()->for($this->utilisateur)->create(['estimated_kcal' => 540]);
        $connu = $repas->items()->create(['label' => 'Nutella', 'quantity' => 2, 'unit' => 'cs', 'kcal' => 240, 'protein_g' => 2.4]);
        $inconnu = $repas->items()->create(['label' => 'Zorglub', 'quantity' => 2, 'unit' => 'cs', 'kcal' => 300, 'protein_g' => 9]);

        Livewire::test(EditMeal::class, ['record' => $repas->id])
            ->set("data.items.record-{$connu->id}.unit", 'cc')
            ->set("data.items.record-{$inconnu->id}.unit", 'cc')
            ->assertSet('data.estimated_kcal', 180)
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertSame([80, '0.8'], [$connu->refresh()->kcal, $connu->protein_g]);
        $this->assertSame([100, '3.0'], [$inconnu->refresh()->kcal, $inconnu->protein_g]);
    }

    /*
     * Scénario: Changer l'unité d'un aliment dont j'ai saisi les valeurs
     *   Étant donné un aliment de ma table dont j'ai corrigé les calories et les protéines
     *   Quand je passe des cuillères à soupe aux grammes, puis reviens aux cuillères
     *   Alors mes valeurs sont converties d'après le volume, puis retrouvées à l'identique
     *   Et elles suivent ensuite la quantité
     */
    public function test_une_valeur_saisie_est_convertie_entre_cuilleres_et_grammes(): void
    {
        Repeater::fake();
        $formulaire = Livewire::test(CreateMeal::class)
            ->set('data.items', [['label' => 'Nutella', 'quantity' => null, 'unit' => 'cs', 'kcal' => null, 'protein_g' => null]])
            ->set('data.items.0.quantity', 2)
            ->set('data.items.0.kcal', 301)
            ->set('data.items.0.protein_g', 6)
            ->set('data.items.0.unit', 'g');
        $this->assertLigne($formulaire, ['kcal' => 20, 'protein_g' => 0.4]);

        $formulaire->set('data.items.0.unit', 'cs');
        $this->assertLigne($formulaire, ['kcal' => 301, 'protein_g' => 6.0]);

        $formulaire->set('data.items.0.quantity', 4);
        $this->assertLigne($formulaire, ['kcal' => 602, 'protein_g' => 12.0]);
    }

    /*
     * Scénario: Passer à une portion que ma table connaît
     *   Étant donné un repas enregistré avec un biscuit pesé en grammes, aux valeurs différentes de ma table
     *   Et ma table qui connaît les calories et les protéines d'un biscuit
     *   Quand je passe à la portion
     *   Alors les calories et les protéines sont celles de ma table
     */
    public function test_passer_a_une_portion_connue_prend_les_valeurs_de_la_table(): void
    {
        ReferenceFood::factory()->for($this->utilisateur)->parPiece(50, '1 biscuit')->create(['label' => 'Biscuit maison', 'protein_per_unit' => 2]);
        $repas = Meal::factory()->for($this->utilisateur)->create(['estimated_kcal' => 300]);
        $ligne = $repas->items()->create(['label' => 'Biscuit maison', 'quantity' => 3, 'unit' => 'g', 'kcal' => 300, 'protein_g' => 10]);

        Livewire::test(EditMeal::class, ['record' => $repas->id])
            ->set("data.items.record-{$ligne->id}.unit", 'portion')
            ->assertSet("data.items.record-{$ligne->id}.kcal", 150)
            ->assertSet("data.items.record-{$ligne->id}.protein_g", 6.0)
            ->assertDontSee('Valeur de l\'ancienne unité');
    }

    /*
     * Scénario: Être averti que les valeurs n'ont pas pu être converties
     *   Étant donné un repas enregistré avec un aliment inconnu, en grammes
     *   Quand je passe à la portion
     *   Alors les calories et les protéines sont gardées, et un message m'invite à les vérifier
     *   Quand j'indique la nouvelle quantité
     *   Alors le message disparaît
     */
    public function test_une_valeur_impossible_a_convertir_est_gardee_et_signalee(): void
    {
        $repas = Meal::factory()->for($this->utilisateur)->create(['estimated_kcal' => 300]);
        $ligne = $repas->items()->create(['label' => 'Zorglub', 'quantity' => 200, 'unit' => 'g', 'kcal' => 300, 'protein_g' => 10]);

        Livewire::test(EditMeal::class, ['record' => $repas->id])
            ->assertDontSee('Valeur de l\'ancienne unité')
            ->set("data.items.record-{$ligne->id}.unit", 'portion')
            ->assertSet("data.items.record-{$ligne->id}.kcal", 300)
            ->assertSee('Valeur de l\'ancienne unité')
            ->set("data.items.record-{$ligne->id}.quantity", 1)
            ->assertSet("data.items.record-{$ligne->id}.kcal", 300)
            ->assertDontSee('Valeur de l\'ancienne unité');
    }

    public function test_corriger_la_quantite_d_un_repas_enregistre_recalcule_calories_et_proteines(): void
    {
        $repas = Meal::factory()->for($this->utilisateur)->create(['estimated_kcal' => 313]);
        $inconnu = $repas->items()->create(['label' => 'Zorglub', 'quantity' => 200, 'unit' => 'g', 'kcal' => 300, 'protein_g' => 10]);
        // 15 g de banane, arrondis : la valeur de la table (89) sert, pas celle déduite de 13 kcal (86,7)
        $banane = $repas->items()->create(['label' => 'Banane', 'quantity' => 15, 'unit' => 'g', 'kcal' => 13, 'protein_g' => 0.2]);

        Livewire::test(EditMeal::class, ['record' => $repas->id])
            ->set("data.items.record-{$inconnu->id}.quantity", 100)
            ->set("data.items.record-{$banane->id}.quantity", 150)
            ->assertSet('data.estimated_kcal', 284)
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertSame([150, '5.0'], [$inconnu->refresh()->kcal, $inconnu->protein_g]);
        $this->assertSame(134, $banane->refresh()->kcal);
        $this->assertSame(284, $repas->refresh()->estimated_kcal);
    }

    public function test_un_aliment_connu_est_retrouve_par_une_requete_ciblee_malgre_casse_et_accents(): void
    {
        $lectures = [];
        DB::listen(function (QueryExecuted $requete) use (&$lectures): void {
            if (str_contains($requete->sql, 'from "reference_foods"')) {
                $lectures[] = $requete->sql;
            }
        });

        // Épinards (hachés, cuits) : 33 kcal/100 g
        $this->assertSame(66, ReferenceFood::caloriesPour('  ÉPINARDS (hachés,  cuits) ', 200, 'g'));
        $this->assertCount(1, $lectures);
        $this->assertStringContainsString('"normalized_label" = ?', $lectures[0]);
    }

    public function test_le_budget_restant_du_jour_est_affiche_avant_l_enregistrement(): void
    {
        Meal::factory()->for($this->utilisateur)->create(['eaten_at' => '2026-12-03 08:00', 'estimated_kcal' => 500]);
        Meal::factory()->for($this->utilisateur)->create(['eaten_at' => '2026-12-02 20:00', 'estimated_kcal' => 900]);
        Meal::factory()->for(User::factory()->create())->create(['eaten_at' => '2026-12-03 09:00', 'estimated_kcal' => 1000]);

        Livewire::test(CreateMeal::class)
            ->fillForm(['estimated_kcal' => 1500])
            ->assertSee('Budget restant ce jour-là : 1 300 kcal')
            ->assertSee('Après ce repas : dépassement de 200 kcal.')
            ->fillForm(['estimated_kcal' => 700])
            ->assertSee('Après ce repas : il restera 600 kcal.')
            ->fillForm(['eaten_at' => '2026-12-02 12:00'])
            ->assertSee('Budget restant ce jour-là : 900 kcal');

        Meal::factory()->for($this->utilisateur)->create(['eaten_at' => '2026-12-03 12:00', 'estimated_kcal' => 1500]);

        Livewire::test(CreateMeal::class)
            ->fillForm(['estimated_kcal' => 100])
            ->assertSee('Budget de ce jour-là déjà dépassé de 200 kcal')
            ->assertSee('Après ce repas : dépassement de 300 kcal.');
    }

    /**
     * Le formulaire est « live » : chaque saisie recalcule le budget. Une seule
     * lecture des repas, limitée au jour du repas.
     */
    public function test_le_budget_du_formulaire_ne_lit_qu_une_fois_les_repas_du_jour(): void
    {
        Meal::factory()->for($this->utilisateur)->create(['eaten_at' => '2026-12-03 08:00', 'estimated_kcal' => 500]);
        Meal::factory()->for($this->utilisateur)->count(3)->create(['eaten_at' => '2026-11-15 12:00']);
        $formulaire = Livewire::test(CreateMeal::class);

        $lectures = [];
        DB::listen(function (QueryExecuted $requete) use (&$lectures): void {
            if (str_contains($requete->sql, '"estimated_kcal"') && str_contains($requete->sql, 'from "meals"')) {
                $lectures[] = array_map(fn (mixed $valeur): mixed => $valeur instanceof DateTimeInterface ? $valeur->format('Y-m-d H:i:s') : $valeur, $requete->bindings);
            }
        });

        $formulaire->fillForm(['estimated_kcal' => 700])->assertSee('Budget restant ce jour-là : 1 300 kcal');

        $this->assertCount(1, $lectures);
        $this->assertContains('2026-12-03 00:00:00', $lectures[0]);
    }

    public function test_la_liste_groupe_les_repas_par_jour_avec_le_total_du_jour(): void
    {
        Meal::factory()->for($this->utilisateur)->create(['eaten_at' => '2026-12-03 08:00', 'estimated_kcal' => 400]);
        Meal::factory()->for($this->utilisateur)->create(['eaten_at' => '2026-12-03 12:30', 'estimated_kcal' => 750]);
        Meal::factory()->for($this->utilisateur)->create(['eaten_at' => '2026-12-02 20:00', 'estimated_kcal' => 900]);

        Livewire::test(ListMeals::class)
            ->assertSeeInOrder(['Jeudi 3 décembre 2026 — 1 150 kcal', 'Mercredi 2 décembre 2026 — 900 kcal']);
    }

    public function test_sans_objectif_le_formulaire_invite_a_en_fixer_un(): void
    {
        $this->actingAs(User::factory()->create());

        Livewire::test(CreateMeal::class)->assertSee('fixez d\'abord un objectif dans « Objectifs »');
    }

    public function test_un_repas_anterieur_est_accepte_mais_pas_un_repas_futur_ni_sans_calories(): void
    {
        Livewire::test(CreateMeal::class)
            ->fillForm(['eaten_at' => '2026-11-20 20:00', 'moment' => 'Dîner', 'estimated_kcal' => 800])
            ->call('create')
            ->assertHasNoFormErrors();

        Livewire::test(CreateMeal::class)
            ->fillForm(['eaten_at' => '2026-12-05 12:00', 'estimated_kcal' => 800])
            ->call('create')
            ->assertHasFormErrors(['eaten_at']);

        Livewire::test(CreateMeal::class)
            ->fillForm(['estimated_kcal' => null])
            ->call('create')
            ->assertHasFormErrors(['estimated_kcal' => 'required']);

        $this->assertSame(['2026-11-20'], Meal::pluck('eaten_at')->map->toDateString()->all());
    }

    public function test_un_contexte_deja_employe_garde_son_orthographe_aux_majuscules_et_espaces_pres(): void
    {
        Meal::factory()->for($this->utilisateur)->create(['context_tag' => 'Repas amis']);
        Meal::factory()->for(User::factory()->create())->create(['context_tag' => 'REPAS AMIS']);

        Livewire::test(CreateMeal::class)
            ->fillForm(['estimated_kcal' => 700, 'context_tag' => '  repas   AMIS '])
            ->call('create')
            ->assertHasNoFormErrors();

        Livewire::test(CreateMeal::class)
            ->fillForm(['estimated_kcal' => 400, 'context_tag' => ' aéroclub '])
            ->call('create')
            ->assertHasNoFormErrors();

        $this->assertSame(['Repas amis', 'aéroclub'], Meal::contextesConnus());
        $this->assertSame(2, Meal::query()->where('context_tag', 'Repas amis')->count());
    }

    public function test_l_heure_du_repas_est_celle_de_paris_meme_juste_apres_minuit(): void
    {
        // 23 h 30 UTC le 6 décembre : déjà 0 h 30 le 7 décembre à Paris
        Carbon::setTestNow(CarbonImmutable::parse('2026-12-06 23:30', 'UTC'));

        $formulaire = Livewire::test(CreateMeal::class);
        $this->assertStringStartsWith('2026-12-07 00:30', (string) $formulaire->get('data.eaten_at'));

        $formulaire->fillForm(['eaten_at' => '2026-12-07 00:15', 'estimated_kcal' => 300])
            ->call('create')
            ->assertHasNoFormErrors();

        $this->assertSame('2026-12-07 00:15', Meal::query()->sole()->eaten_at->format('Y-m-d H:i'));
    }

    public function test_le_moment_propose_suit_l_heure_de_paris(): void
    {
        // 10 h 30 UTC : 11 h 30 à Paris, l'heure du déjeuner
        Carbon::setTestNow(CarbonImmutable::parse('2026-12-07 10:30', 'UTC'));

        $this->assertSame('Déjeuner', Livewire::test(CreateMeal::class)->get('data.moment'));
    }

    public function test_un_repas_est_corrige_puis_supprime_et_les_graphiques_se_rafraichissent(): void
    {
        $repas = Meal::factory()->for($this->utilisateur)->create(['estimated_kcal' => 600, 'moment' => 'Déjeuner']);

        Livewire::test(EditMeal::class, ['record' => $repas->getRouteKey()])
            ->fillForm(['estimated_kcal' => 750, 'moment' => 'Brunch'])
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertSame(750, $repas->refresh()->estimated_kcal);
        $this->assertSame('Brunch', $repas->moment);

        Livewire::test(ListMeals::class)
            ->callAction(TestAction::make('delete')->table($repas))
            ->assertDispatched(Graphique::EVENEMENT_RAFRAICHIR);

        $this->assertModelMissing($repas);
    }

    public function test_la_photo_est_privee_servie_par_url_signee_et_retirable_sans_supprimer_le_repas(): void
    {
        Livewire::test(CreateMeal::class)
            ->fillForm(['estimated_kcal' => 600, 'photo_paths' => [UploadedFile::fake()->image('assiette.jpg')]])
            ->call('create')
            ->assertHasNoFormErrors();

        $repas = Meal::sole();
        [$chemin] = $repas->photo_paths;
        $this->assertStringStartsWith('repas/'.$this->utilisateur->id.'/', $chemin);
        Storage::disk(Meal::DISQUE_PHOTOS)->assertExists($chemin);
        $repas->items()->create(['label' => 'Riz', 'kcal' => 600, 'photo_path' => $chemin]);

        Livewire::test(ListMeals::class)
            ->assertSeeHtml('expiration=')
            ->callAction(TestAction::make('retirerPhotos')->table($repas))
            ->assertNotified('Photos retirées');

        $this->assertNull($repas->refresh()->photo_paths);
        $this->assertNull($repas->items()->sole()->photo_path);
        Storage::disk(Meal::DISQUE_PHOTOS)->assertMissing($chemin);
        $this->assertModelExists($repas);
    }

    public function test_supprimer_un_repas_efface_sa_photo(): void
    {
        Storage::disk(Meal::DISQUE_PHOTOS)->put(Meal::dossierPhotos($this->utilisateur->id).'/photo.jpg', 'image');
        $repas = Meal::factory()->for($this->utilisateur)->create(['photo_paths' => [Meal::dossierPhotos($this->utilisateur->id).'/photo.jpg']]);

        $repas->delete();

        Storage::disk(Meal::DISQUE_PHOTOS)->assertMissing(Meal::dossierPhotos($this->utilisateur->id).'/photo.jpg');
    }

    public function test_supprimer_un_compte_efface_les_photos_de_ses_repas(): void
    {
        $disque = Storage::disk(Meal::DISQUE_PHOTOS);
        $autre = User::factory()->create();
        $disque->put('repas/'.$this->utilisateur->id.'/assiette.jpg', 'image');
        $disque->put('repas/'.$autre->id.'/assiette.jpg', 'image');
        Meal::factory()->for($this->utilisateur)->create(['photo_paths' => ['repas/'.$this->utilisateur->id.'/assiette.jpg']]);

        $this->utilisateur->delete();

        $disque->assertMissing('repas/'.$this->utilisateur->id);
        $disque->assertExists('repas/'.$autre->id.'/assiette.jpg');
    }

    public function test_les_repas_sont_isoles_entre_utilisateurs(): void
    {
        $miens = Meal::factory()->for($this->utilisateur)->count(2)->create(['eaten_at' => '2026-12-01 12:00']);
        $sien = Meal::factory()->for(User::factory()->create())->create(['eaten_at' => '2026-12-01 12:00']);

        Livewire::test(ListMeals::class)
            ->assertCanSeeTableRecords($miens)
            ->assertCanNotSeeTableRecords([$sien]);

        $this->get('/app/repas/'.$sien->id.'/edit')->assertNotFound();
        $this->assertFalse($this->utilisateur->can('update', $sien));
    }

    public function test_le_moment_propose_suit_l_heure(): void
    {
        $this->assertSame('Petit-déjeuner', MealForm::momentProbable(CarbonImmutable::parse('2026-12-03 07:30')));
        $this->assertSame('Déjeuner', MealForm::momentProbable(CarbonImmutable::parse('2026-12-03 12:30')));
        $this->assertSame('Goûter', MealForm::momentProbable(CarbonImmutable::parse('2026-12-03 16:30')));
        $this->assertSame('Dîner', MealForm::momentProbable(CarbonImmutable::parse('2026-12-03 20:00')));
    }
}
