<?php

namespace Tests\Feature;

use App\Assistant\PropositionNutriments;
use App\Filament\App\Resources\ReferenceFoods\Pages\ManageReferenceFoods;
use App\Models\Meal;
use App\Models\MealItem;
use App\Models\ReferenceFood;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Laraskel\Llm\EchecLlm;
use Laraskel\Llm\Models\EchangeLlm;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use Prism\Prism\Facades\Prism;
use Prism\Prism\Testing\StructuredResponseFake;
use Prism\Prism\ValueObjects\Usage;
use Tests\TestCase;

/**
 * Glucides, lipides et fibres dans la table de l'utilisateur (FR-81, FR-82). Le
 * fournisseur de l'assistant est simulé par `Prism::fake()` : aucun appel réseau.
 *
 * @feature Nutriments
 */
class NutrimentsTableTest extends TestCase
{
    private User $utilisateur;

    protected function setUp(): void
    {
        parent::setUp();
        config(['laraskel-llm.fournisseur' => 'anthropic', 'laraskel-llm.modele' => 'modele-de-test']);
        $this->utilisateur = User::factory()->create();
        $this->actingAs($this->utilisateur);
    }

    /**
     * @param  array<string, mixed>  $valeurs
     */
    private function aliment(string $nom, array $valeurs = []): ReferenceFood
    {
        return ReferenceFood::factory()->for($this->utilisateur)->create(['label' => $nom] + $valeurs);
    }

    /**
     * @return list<?string>
     */
    private static function pour100(?ReferenceFood $aliment): array
    {
        return [$aliment?->carb_per_100, $aliment?->fat_per_100, $aliment?->fiber_per_100];
    }

    /**
     * @param  list<array{int, ?float, ?float, ?float}>  $aliments  numéro, glucides, lipides, fibres
     */
    private static function reponse(array $aliments): StructuredResponseFake
    {
        return StructuredResponseFake::make()->withUsage(new Usage(500, 100))->withStructured(['aliments' => array_map(
            fn (array $aliment): array => array_combine(['numero', 'glucides', 'lipides', 'fibres'], $aliment),
            $aliments,
        )]);
    }

    /*
     * Scénario: Un nouveau compte connaît déjà les nutriments des aliments sûrs
     *   Quand une personne crée son compte
     *   Alors les aliments de sa table qui correspondent sûrement à un aliment officiel ont leurs glucides, lipides et fibres
     *   Mais les autres les ont inconnus, et non nuls
     */
    public function test_un_nouveau_compte_recoit_les_nutriments_des_aliments_surs(): void
    {
        $this->actingAs(User::factory()->avecTableReference()->create());

        $this->assertSame(['33.2', '0.7', '1.4'], self::pour100(ReferenceFood::duLibelle('Riz blanc cuit')));
        $this->assertSame([null, null, null], self::pour100(ReferenceFood::duLibelle('Baguette tradition')));
    }

    /*
     * Scénario: Compléter les tables existantes sans perdre une correction
     *   Étant donné un riz sans nutriments, un autre dont j'ai noté les fibres, et un plat maison
     *   Quand l'administrateur complète les tables
     *   Alors le riz reçoit les valeurs officielles et mes fibres sont conservées
     *   Et le plat maison reste à compléter
     *   Et une seconde fois ne change plus rien
     */
    public function test_la_commande_complete_sans_ecraser_et_se_relance_sans_effet(): void
    {
        $riz = $this->aliment('Riz blanc cuit', ['kcal_per_100' => 130]);
        $corrige = $this->aliment('Oeuf dur', ['kcal_per_100' => 142, 'fiber_per_100' => 1.5]);
        $plat = $this->aliment('Plat de Mamie', ['kcal_per_100' => 150]);

        $this->artisan('miam:completer-nutriments', ['email' => $this->utilisateur->email])
            ->expectsOutputToContain('2 aliment(s) complété(s), 1 encore incomplet(s)')
            ->assertSuccessful();

        $this->assertSame(['33.2', '0.7', '1.4'], self::pour100($riz->refresh()));
        $this->assertNotNull($corrige->refresh()->fat_per_100);
        $this->assertSame('1.5', $corrige->fiber_per_100);
        $this->assertSame([null, null, null], self::pour100($plat->refresh()));

        $this->artisan('miam:completer-nutriments')->expectsOutputToContain('0 aliment(s) complété(s), 1 encore incomplet(s)')->assertSuccessful();
        $this->artisan('miam:completer-nutriments', ['email' => 'personne@example.test'])->expectsOutputToContain('Aucun compte avec l\'adresse')->assertFailed();
    }

    /*
     * Scénario: Saisir les nutriments d'un aliment
     *   Étant donné l'étiquette d'un produit
     *   Quand j'ajoute l'aliment avec ses glucides et ses fibres, sans connaître ses lipides
     *   Alors les valeurs sont enregistrées, et les lipides restent inconnus
     *   Quand je remplis un autre aliment depuis la table officielle
     *   Alors ses glucides, lipides et fibres sont repris
     */
    public function test_les_nutriments_se_saisissent_ou_se_reprennent_de_la_table_officielle(): void
    {
        Livewire::test(ManageReferenceFoods::class)
            ->callAction('create', data: ['label' => 'Barre', 'kcal_per_100' => 400, 'carb_per_100' => 60, 'fiber_per_100' => 0, 'kcal_per_unit' => 100, 'unit_label' => '1 barre', 'carb_per_unit' => 15])
            ->assertHasNoFormErrors();

        $barre = ReferenceFood::duLibelle('Barre');
        $this->assertSame(['60.0', null, '0.0'], self::pour100($barre));
        $this->assertSame(15.0, $barre?->valeur('pièce', 'carb'));
        $this->assertSame(9.0, $barre->valeur('cs', 'carb'), 'une cuillère à soupe : 15 g');

        Livewire::test(ManageReferenceFoods::class)
            ->mountAction('create')
            ->set('mountedActions.0.data.ciqual', '9811')
            ->callMountedAction()
            ->assertHasNoFormErrors();

        $this->assertSame(['31.4', '1.1', '2.2'], self::pour100(ReferenceFood::duLibelle('Pâtes sèches, standard, cuites, sans sel ajouté')));
    }

    /*
     * Scénario: Des nutriments plus lourds que l'aliment sont refusés
     *   Étant donné 30 g de protéines, 50 g de glucides et 30 g de lipides pour 100 g
     *   Quand j'enregistre l'aliment
     *   Alors il est refusé et le message donne le total de 110 g
     *   Et il l'est aussi, sans protéines connues, avec 80 g de glucides et 30 g de lipides
     */
    public function test_des_nutriments_de_plus_de_100_g_sont_refuses(): void
    {
        $page = Livewire::test(ManageReferenceFoods::class)
            ->callAction('create', data: ['label' => 'Impossible', 'kcal_per_100' => 500, 'protein_per_100' => 30, 'carb_per_100' => 50, 'fat_per_100' => 30])
            ->assertHasFormErrors(['protein_per_100']);
        $this->assertStringContainsString('110,0 g pour 100 g', implode(' ', $page->errors()->all()));

        Livewire::test(ManageReferenceFoods::class)
            ->callAction('create', data: ['label' => 'Impossible', 'kcal_per_100' => 500, 'carb_per_100' => 80, 'fat_per_100' => 30])
            ->assertHasFormErrors(['carb_per_100']);

        $this->assertSame(0, ReferenceFood::query()->count());
    }

    /*
     * Scénario: Accepter, corriger ou refuser les propositions de l'assistant
     *   Étant donné un gâteau souvent mangé, une soupe dont je connais les fibres et une tarte
     *   Quand je demande les valeurs manquantes
     *   Alors l'assistant reçoit mes aliments, les plus mangés d'abord, sans ceux d'une autre personne
     *   Et rien n'est enregistré avant mon accord
     *   Quand je donne à la tarte plus de nutriments que son poids
     *   Alors tout l'enregistrement est refusé
     *   Quand je corrige le gâteau, accepte la soupe et refuse la tarte
     *   Alors le gâteau et la soupe sont complétés et mes fibres sont conservées
     *   Mais la tarte reste inconnue et ne m'est pas reproposée aussitôt
     */
    public function test_les_propositions_s_acceptent_se_corrigent_ou_se_refusent(): void
    {
        $tarte = $this->aliment('A tarte', ['kcal_per_100' => 250]);
        $soupe = $this->aliment('B soupe', ['kcal_per_100' => 50, 'fiber_per_100' => 3]);
        $gateau = $this->aliment('C gâteau', ['kcal_per_100' => null, 'kcal_per_unit' => 300, 'unit_label' => '1 part']);
        MealItem::factory()->for(Meal::factory()->for($this->utilisateur))->create(['reference_food_id' => $gateau->id]);
        ReferenceFood::factory()->create(['label' => 'Aliment du voisin']);

        $modele = Prism::fake([self::reponse([[1, 40, 12, 1], [2, 30, 10, 2], [3, 6, 2, 1]])]);

        $page = Livewire::test(ManageReferenceFoods::class)->mountAction('proposerNutriments')->assertActionMounted('proposerNutriments');
        $this->assertSame([null, null], [$tarte->refresh()->carb_per_100, $gateau->refresh()->carb_per_unit]);

        $propositions = $page->get('mountedActions.0.data.propositions');
        $this->assertSame(['C gâteau (1 part)', 'A tarte (pour 100 g)', 'B soupe (pour 100 g)'], array_column($propositions, 'nom'));
        $this->assertSame(3.0, (float) array_values($propositions)[2]['fiber'], 'la valeur connue est montrée, pas celle de l\'assistant');
        [$duGateau, $deLaTarte] = array_keys($propositions);

        $page->set("mountedActions.0.data.propositions.{$deLaTarte}.carb", 95)->callMountedAction()->assertHasFormErrors();
        $this->assertNull($gateau->refresh()->carb_per_unit);

        $page->set("mountedActions.0.data.propositions.{$duGateau}.carb", 45)
            ->set("mountedActions.0.data.propositions.{$deLaTarte}.accepte", false)
            ->callMountedAction()
            ->assertHasNoFormErrors()
            ->assertNotified('2 valeur(s) d\'aliment enregistrée(s)');

        $this->assertSame(['45.0', '12.0', '1.0'], array_values($gateau->refresh()->only(['carb_per_unit', 'fat_per_unit', 'fiber_per_unit'])));
        $this->assertSame(['6.0', '2.0', '3.0'], self::pour100($soupe->refresh()));
        $this->assertSame([null, null, null], self::pour100($tarte->refresh()));

        $page->mountAction('proposerNutriments')->assertActionNotMounted()->assertNotified('Rien à proposer');

        $this->assertSame(PropositionNutriments::CAS_USAGE, EchangeLlm::query()->sole()->cas_usage);
        $modele->assertRequest(function (array $requetes): void {
            $this->assertStringContainsString('1. C gâteau (1 part) : 300 kcal', $requetes[0]->prompt());
            $this->assertStringNotContainsString('voisin', $requetes[0]->prompt());
        });
    }

    /*
     * Scénario: L'assistant n'est pas disponible
     *   Étant donné un serveur sans assistant
     *   Quand je demande les valeurs manquantes
     *   Alors un message l'explique, rien ne s'ouvre et rien n'est enregistré
     */
    public function test_sans_assistant_l_echec_est_explique(): void
    {
        config(['laraskel-llm.fournisseur' => 'simulation']);
        $tarte = $this->aliment('Tarte', ['kcal_per_100' => 250]);

        Livewire::test(ManageReferenceFoods::class)
            ->mountAction('proposerNutriments')
            ->assertActionNotMounted()
            ->assertNotified('Proposition impossible');

        $this->assertSame([null, null, null], self::pour100($tarte->refresh()));
    }

    /*
     * Scénario: Une proposition impossible est écartée et signalée
     *   Étant donné deux aliments sans nutriments
     *   Quand l'assistant donne au premier bien plus d'énergie que ses calories
     *   Alors seul le second m'est proposé, et le premier est nommé
     */
    public function test_une_proposition_incoherente_est_ecartee_et_nommee(): void
    {
        $this->aliment('A bouillon', ['kcal_per_100' => 10]);
        $this->aliment('B tarte', ['kcal_per_100' => 250]);
        Prism::fake([self::reponse([[1, 60, 10, 0], [2, 30, 10, 2]])]);

        $page = Livewire::test(ManageReferenceFoods::class)->mountAction('proposerNutriments')->assertNotified('1 aliment(s) sans proposition');

        $this->assertSame(['B tarte (pour 100 g)'], array_column($page->get('mountedActions.0.data.propositions'), 'nom'));
    }

    /**
     * @return array<string, array{array<string, mixed>}>
     */
    public static function reponsesInexploitables(): array
    {
        $aliment = fn (mixed $numero, mixed $glucides, mixed $lipides): array => ['aliments' => [['numero' => $numero, 'glucides' => $glucides, 'lipides' => $lipides, 'fibres' => null]]];

        return [
            'réponse vide' => [[]],
            'aliment non demandé' => [$aliment(7, 30, 10)],
            'aucune valeur' => [$aliment(1, null, null)],
            'valeur négative' => [$aliment(1, -5, 10)],
            'plus lourd que l\'aliment' => [$aliment(1, 90, 20)],
        ];
    }

    /*
     * Scénario: Une réponse inexploitable de l'assistant est refusée
     *   Étant donné un aliment à compléter
     *   Quand l'assistant ne répond pas à la question ou donne des valeurs impossibles
     *   Alors aucune valeur n'est proposée et l'échec est signalé
     */
    /**
     * @param  array<string, mixed>  $donnees
     */
    #[DataProvider('reponsesInexploitables')]
    public function test_une_reponse_inexploitable_est_refusee(array $donnees): void
    {
        $this->aliment('Noix', ['kcal_per_100' => 700]);

        $this->expectException(EchecLlm::class);

        PropositionNutriments::depuisDonnees($donnees, PropositionNutriments::manquantes());
    }

    /*
     * Scénario: On ne complète que sa propre table
     *   Étant donné l'aliment d'une autre personne
     *   Quand une demande falsifiée désigne cet aliment
     *   Alors il n'est pas modifié
     */
    public function test_une_proposition_ne_modifie_pas_l_aliment_d_un_autre(): void
    {
        $this->aliment('Tarte', ['kcal_per_100' => 250]);
        $autre = ReferenceFood::factory()->create(['kcal_per_100' => 250]);
        Prism::fake([self::reponse([[1, 30, 10, 2]])]);

        $page = Livewire::test(ManageReferenceFoods::class)->mountAction('proposerNutriments');
        $ligne = array_key_first($page->get('mountedActions.0.data.propositions'));
        $page->set("mountedActions.0.data.propositions.{$ligne}.cle", $autre->id.':100')->callMountedAction()->assertNotified('Aucun aliment modifié');

        $this->assertNull(DB::table('reference_foods')->where('id', $autre->id)->value('carb_per_100'));
        $this->assertFalse($this->utilisateur->can('update', $autre));
    }
}
