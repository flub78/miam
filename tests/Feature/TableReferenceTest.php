<?php

namespace Tests\Feature;

use App\Enums\OrigineAliment;
use App\Filament\App\Resources\ReferenceFoods\Pages\ManageReferenceFoods;
use App\Models\Meal;
use App\Models\MealItem;
use App\Models\ReferenceFood;
use App\Models\User;
use App\Services\Ciqual;
use App\Services\InitialReferenceFoods;
use App\Services\ListeAliments;
use App\Services\ReferenceFoodLearning;
use Filament\Actions\Testing\TestAction;
use Illuminate\Support\Facades\Auth;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Table de référence calorique : amorçage (FR-27), apprentissage à
 * l'enregistrement d'un repas (FR-23, FR-24), écran de gestion (FR-26),
 * isolation (FR-5).
 */
class TableReferenceTest extends TestCase
{
    private function entree(User $utilisateur, string $libelle): ?ReferenceFood
    {
        return ReferenceFood::withoutGlobalScopes()->where('user_id', $utilisateur->id)->where('label', $libelle)->first();
    }

    /**
     * @param  list<array{label: string, quantity: ?float, unit: ?string, kcal: int}>  $lignes
     */
    private function repasAvec(User $utilisateur, array $lignes): Meal
    {
        $repas = Meal::factory()->for($utilisateur)->create();

        foreach ($lignes as $ligne) {
            MealItem::factory()->for($repas)->create($ligne);
        }

        return $repas;
    }

    public function test_la_table_initiale_est_lue_et_fusionne_les_aliments_presents_dans_les_deux_tableaux(): void
    {
        $entrees = collect(InitialReferenceFoods::entrees())->keyBy('label');

        $this->assertCount(293, $entrees);
        $this->assertSame(['label' => 'Baguette tradition', 'kcal_per_100' => 270.0, 'protein_per_100' => 9.0, 'kcal_per_unit' => null, 'protein_per_unit' => null, 'unit_label' => null], $entrees['Baguette tradition']);
        $this->assertSame(['label' => 'Yaourt Oikos', 'kcal_per_100' => null, 'protein_per_100' => null, 'kcal_per_unit' => 125.0, 'protein_per_unit' => 5.0, 'unit_label' => '1 pot'], $entrees['Yaourt Oikos']);
        $this->assertSame(['label' => 'Miel', 'kcal_per_100' => 300.0, 'protein_per_100' => 0.7, 'kcal_per_unit' => 30.0, 'protein_per_unit' => 0.0, 'unit_label' => '1 cc (~10g)'], $entrees['Miel']);
    }

    public function test_les_aliments_des_comptes_existants_recoivent_leurs_proteines_sans_perdre_une_correction(): void
    {
        $utilisateur = User::factory()->avecTableReference()->create();
        ReferenceFood::withoutGlobalScopes()->update(['protein_per_100' => null, 'protein_per_unit' => null]);
        $this->entree($utilisateur, 'Skyr nature 0%')?->update(['protein_per_100' => 12]);
        $this->entree($utilisateur, 'Kiwi')?->update(['unit_label' => '1 gros']);
        $inconnu = ReferenceFood::factory()->for($utilisateur)->create(['label' => 'Plat maison']);

        InitialReferenceFoods::completerLesProteines();

        $this->assertSame('1.1', $this->entree($utilisateur, 'Banane')?->protein_per_100);
        $this->assertSame('5.0', $this->entree($utilisateur, 'Yaourt Oikos')?->protein_per_unit);
        $this->assertSame('12.0', $this->entree($utilisateur, 'Skyr nature 0%')?->protein_per_100);
        $this->assertNull($this->entree($utilisateur, 'Kiwi')?->protein_per_unit, 'autre portion, autre valeur');
        $this->assertNull($inconnu->refresh()->protein_per_100);
    }

    public function test_la_table_apprend_les_proteines_a_part_des_calories(): void
    {
        $utilisateur = User::factory()->create();
        $riz = ReferenceFood::factory()->for($utilisateur)->create(['label' => 'Riz', 'kcal_per_100' => 130, 'protein_per_100' => 3]);
        $beurre = ReferenceFood::factory()->for($utilisateur)->create(['label' => 'Beurre', 'kcal_per_100' => 750, 'protein_per_100' => 0.7]);

        $ecartees = ReferenceFoodLearning::apprendre($this->repasAvec($utilisateur, [
            ['label' => 'Riz', 'quantity' => 200, 'unit' => 'g', 'kcal' => 260, 'protein_g' => 10], // 5 g/100 g : ajusté
            ['label' => 'Beurre', 'quantity' => 5, 'unit' => 'g', 'kcal' => 38, 'protein_g' => 0], // écart dû au seul arrondi
            ['label' => 'Tofu', 'quantity' => 100, 'unit' => 'g', 'kcal' => 120, 'protein_g' => 12.5], // inconnu : ajouté
            ['label' => 'Œuf', 'quantity' => 2, 'unit' => 'pièce', 'kcal' => 150, 'protein_g' => null],
            ['label' => 'Thon', 'quantity' => 10, 'unit' => 'g', 'kcal' => 12, 'protein_g' => 25], // faute de frappe
        ]));

        $this->assertSame(['130.0', '4.0'], [$riz->refresh()->kcal_per_100, $riz->protein_per_100]);
        $this->assertSame('0.7', $beurre->refresh()->protein_per_100);
        $this->assertSame('12.5', $this->entree($utilisateur, 'Tofu')?->protein_per_100);
        $this->assertNull($this->entree($utilisateur, 'Œuf')?->protein_per_unit);
        $this->assertSame(['120.0', null], [$this->entree($utilisateur, 'Thon')?->kcal_per_100, $this->entree($utilisateur, 'Thon')?->protein_per_100]);
        $this->assertSame(['Thon : 250 g de protéines pour 100 g (maximum 100)'], $ecartees);
    }

    public function test_des_proteines_proposees_d_apres_un_autre_aliment_ne_sont_pas_apprises(): void
    {
        $utilisateur = User::factory()->create();
        ReferenceFood::factory()->for($utilisateur)->create(['label' => 'Riz blanc cuit', 'kcal_per_100' => 130, 'protein_per_100' => 3.3]);

        ReferenceFoodLearning::apprendre($this->repasAvec($utilisateur, [
            ['label' => 'Riz blanc', 'quantity' => 200, 'unit' => 'g', 'kcal' => 250, 'protein_g' => 6.6], // proposées
            ['label' => 'Riz blanc du chef', 'quantity' => 200, 'unit' => 'g', 'kcal' => 300, 'protein_g' => 9], // saisies
        ]));

        $this->assertSame(['125.0', null], [$this->entree($utilisateur, 'Riz blanc')?->kcal_per_100, $this->entree($utilisateur, 'Riz blanc')?->protein_per_100]);
        $this->assertSame('4.5', $this->entree($utilisateur, 'Riz blanc du chef')?->protein_per_100);
    }

    public function test_les_proteines_estimees_deviennent_officielles_sans_perdre_une_correction(): void
    {
        $utilisateur = User::factory()->avecTableReference()->create();
        $this->entree($utilisateur, 'Morbier')?->update(['protein_per_100' => 23]); // ancienne estimation
        $this->entree($utilisateur, 'Comté')?->update(['protein_per_100' => 25]); // correction de l'utilisateur

        $migration = require glob(database_path('migrations/*_use_ciqual_proteins_in_reference_foods.php'))[0];
        $migration->up();

        $this->assertSame('22.4', $this->entree($utilisateur, 'Morbier')?->protein_per_100);
        $this->assertSame('25.0', $this->entree($utilisateur, 'Comté')?->protein_per_100);
    }

    public function test_la_table_officielle_remplit_un_nouvel_aliment(): void
    {
        $utilisateur = User::factory()->create();
        $this->actingAs($utilisateur);

        Livewire::test(ManageReferenceFoods::class)
            ->mountAction('create')
            ->set('mountedActions.0.data.ciqual', '9811')
            ->callMountedAction()
            ->assertHasNoFormErrors();

        $pates = $this->entree($utilisateur, 'Pâtes sèches, standard, cuites, sans sel ajouté');
        $this->assertSame(['167.0', '6.7'], [$pates?->kcal_per_100, $pates?->protein_per_100]);
    }

    public function test_un_fichier_absent_est_signale_avec_son_chemin(): void
    {
        $this->expectExceptionMessage('Table de référence initiale introuvable ou illisible : /inexistant/calories.md.');

        InitialReferenceFoods::entrees('/inexistant/calories.md');
    }

    public function test_un_nouveau_compte_recoit_la_table_initiale(): void
    {
        $utilisateur = User::create(['name' => 'Nouveau', 'email' => 'nouveau@example.test', 'password' => 'un-mot-de-passe-solide']);

        $this->assertSame(293, ReferenceFood::withoutGlobalScopes()->where('user_id', $utilisateur->id)->count());
        $this->assertSame('125.0', $this->entree($utilisateur, 'Yaourt Oikos')?->kcal_per_unit);
    }

    /**
     * Les tests n'amorcent la table que s'ils en ont besoin : 293 lignes par
     * utilisateur créé ralentissaient toute la suite.
     */
    public function test_la_factory_n_amorce_la_table_que_sur_demande(): void
    {
        $sans = User::factory()->create();
        $avec = User::factory()->avecTableReference()->create();

        $this->assertSame(0, ReferenceFood::withoutGlobalScopes()->where('user_id', $sans->id)->count());
        $this->assertSame(293, ReferenceFood::withoutGlobalScopes()->where('user_id', $avec->id)->count());
    }

    public function test_la_commande_retroactive_complete_sans_doubler_ni_ecraser_les_corrections(): void
    {
        $utilisateur = User::factory()->avecTableReference()->create();
        $this->entree($utilisateur, 'Banane')?->update(['kcal_per_100' => 95]);
        $this->entree($utilisateur, 'Avocat')?->delete();

        $this->artisan('miam:amorcer-table-reference', ['email' => $utilisateur->email])
            ->expectsOutputToContain($utilisateur->email.' : 1 aliment(s) ajouté(s).')
            ->assertSuccessful();
        $this->artisan('miam:amorcer-table-reference', ['email' => $utilisateur->email])
            ->expectsOutputToContain('0 aliment(s) ajouté(s) au total.')
            ->assertSuccessful();

        $this->assertSame(293, ReferenceFood::withoutGlobalScopes()->where('user_id', $utilisateur->id)->count());
        $this->assertSame('95.0', $this->entree($utilisateur, 'Banane')?->kcal_per_100);
    }

    public function test_la_commande_signale_une_adresse_inconnue(): void
    {
        $this->artisan('miam:amorcer-table-reference', ['email' => 'personne@example.test'])
            ->expectsOutputToContain('Aucun compte avec l\'adresse « personne@example.test »')
            ->assertFailed();
    }

    public function test_un_aliment_pese_inconnu_est_ajoute_a_la_table_et_rattache_a_sa_ligne(): void
    {
        $utilisateur = User::factory()->avecTableReference()->create();
        $repas = $this->repasAvec($utilisateur, [
            ['label' => 'Quiche aux poireaux', 'quantity' => 150, 'unit' => 'g', 'kcal' => 390],
            ['label' => 'Chouquette', 'quantity' => 3, 'unit' => 'pièce', 'kcal' => 105],
        ]);

        ReferenceFoodLearning::apprendre($repas);

        $quiche = $this->entree($utilisateur, 'Quiche aux poireaux');
        $this->assertSame('260.0', $quiche?->kcal_per_100);
        $this->assertNull($quiche->kcal_per_unit);
        $chouquette = $this->entree($utilisateur, 'Chouquette');
        $this->assertSame('35.0', $chouquette?->kcal_per_unit);
        $this->assertSame('1 pièce', $chouquette->unit_label);
        $this->assertSame([$quiche->id, $chouquette->id], $repas->items()->orderBy('id')->pluck('reference_food_id')->all());
    }

    public function test_un_aliment_sans_quantite_precise_n_est_pas_ajoute_mais_un_aliment_connu_est_rattache(): void
    {
        $utilisateur = User::factory()->avecTableReference()->create();
        $repas = $this->repasAvec($utilisateur, [
            ['label' => 'Assiette de crudités', 'quantity' => null, 'unit' => null, 'kcal' => 150],
            ['label' => 'banane', 'quantity' => null, 'unit' => null, 'kcal' => 100],
        ]);

        ReferenceFoodLearning::apprendre($repas);

        $this->assertNull($this->entree($utilisateur, 'Assiette de crudités'));
        $this->assertSame($this->entree($utilisateur, 'Banane')?->id, $repas->items()->where('label', 'banane')->value('reference_food_id'));
        $this->assertSame('89.0', $this->entree($utilisateur, 'Banane')?->kcal_per_100);
    }

    public function test_un_ecart_dans_le_seuil_ne_change_pas_la_valeur_connue(): void
    {
        $utilisateur = User::factory()->avecTableReference()->create();
        // Banane : 89 kcal/100 g ; 102 kcal/100 g = +14,6 %, sous le seuil de 15 %
        ReferenceFoodLearning::apprendre($this->repasAvec($utilisateur, [['label' => 'Banane', 'quantity' => 100, 'unit' => 'g', 'kcal' => 102]]));

        $this->assertSame('89.0', $this->entree($utilisateur, 'Banane')?->kcal_per_100);
    }

    public function test_un_ecart_au_dela_du_seuil_ajuste_la_valeur_sans_doublon(): void
    {
        $utilisateur = User::factory()->avecTableReference()->create();
        // Banane : 89 kcal/100 g ; 120 g pour 132 kcal = 110 kcal/100 g (+23,6 %) : moyenne 99,5
        ReferenceFoodLearning::apprendre($this->repasAvec($utilisateur, [['label' => ' BANANE ', 'quantity' => 120, 'unit' => 'g', 'kcal' => 132]]));

        $this->assertSame(1, ReferenceFood::withoutGlobalScopes()->where('user_id', $utilisateur->id)->whereRaw('lower(label) like ?', ['%banane%'])->count());
        $this->assertSame('99.5', $this->entree($utilisateur, 'Banane')?->kcal_per_100);
    }

    public function test_une_valeur_manquante_d_une_entree_connue_est_completee(): void
    {
        $utilisateur = User::factory()->avecTableReference()->create();
        ReferenceFoodLearning::apprendre($this->repasAvec($utilisateur, [['label' => 'Banane', 'quantity' => 1, 'unit' => 'pièce', 'kcal' => 105]]));

        $banane = $this->entree($utilisateur, 'Banane');
        $this->assertSame('89.0', $banane?->kcal_per_100);
        $this->assertSame('105.0', $banane->kcal_per_unit);
        $this->assertSame('1 pièce', $banane->unit_label);
    }

    public function test_une_cuillere_enrichit_la_valeur_par_portion_sans_toucher_celle_pour_100_g(): void
    {
        $utilisateur = User::factory()->create();
        $aliment = fn (array $valeurs) => ReferenceFood::factory()->for($utilisateur)->create($valeurs + ['kcal_per_100' => null, 'protein_per_100' => null]);
        $aliment(['label' => 'Test huile', 'kcal_per_100' => 900]);
        $aliment(['label' => 'Test cacao', 'kcal_per_100' => 400]);
        $aliment(['label' => 'Test miel', 'kcal_per_unit' => 30, 'unit_label' => '1 cuillère à café']);
        $aliment(['label' => 'Test yaourt', 'kcal_per_unit' => 125, 'unit_label' => '1 pot']);

        $ecartees = ReferenceFoodLearning::apprendre($this->repasAvec($utilisateur, [
            ['label' => 'Test sauce', 'quantity' => 2, 'unit' => 'cs', 'kcal' => 100, 'protein_g' => 1],
            ['label' => 'Test huile', 'quantity' => 1, 'unit' => 'cs', 'kcal' => 135],
            ['label' => 'Test cacao', 'quantity' => 1, 'unit' => 'cc', 'kcal' => 10],
            ['label' => 'Test miel', 'quantity' => 1, 'unit' => 'cs', 'kcal' => 120],
            ['label' => 'Test yaourt', 'quantity' => 1, 'unit' => 'cs', 'kcal' => 15],
            ['label' => 'Test faute', 'quantity' => 1, 'unit' => 'cc', 'kcal' => 450],
        ]));

        $valeurs = fn (string $libelle): array => array_values((array) $this->entree($utilisateur, $libelle)?->only(['kcal_per_100', 'kcal_per_unit', 'unit_label']));
        $this->assertSame([null, '50.0', '1 cs'], $valeurs('Test sauce'));
        $this->assertSame('0.5', $this->entree($utilisateur, 'Test sauce')?->protein_per_unit);
        $this->assertSame(['900.0', null, null], $valeurs('Test huile'), 'valeur déjà donnée par la table');
        $this->assertSame(['400.0', '10.0', '1 cc'], $valeurs('Test cacao'), 'poudre légère : la cuillère a sa propre valeur');
        $this->assertSame([null, '35.0', '1 cuillère à café'], $valeurs('Test miel'), '120 kcal/cs = 40 kcal/cc, moyenne avec 30');
        $this->assertSame([null, '125.0', '1 pot'], $valeurs('Test yaourt'));
        $this->assertNull($this->entree($utilisateur, 'Test faute'));
        $this->assertSame(['Test faute : 450 kcal par cc (maximum 45)'], $ecartees);
    }

    public function test_une_valeur_invraisemblable_n_est_pas_apprise_et_est_signalee(): void
    {
        $utilisateur = User::factory()->avecTableReference()->create();

        // 900 kcal pour 0,1 g = 900 000 kcal/100 g ; 9 500 kcal la portion
        $ecartees = ReferenceFoodLearning::apprendre($this->repasAvec($utilisateur, [
            ['label' => 'Pâte à tartiner', 'quantity' => 0.1, 'unit' => 'g', 'kcal' => 900],
            ['label' => 'Banane', 'quantity' => 1, 'unit' => 'portion', 'kcal' => 9500],
            ['label' => 'Huile d\'olive', 'quantity' => 10, 'unit' => 'ml', 'kcal' => 90],
        ]));

        $this->assertSame([
            'Pâte à tartiner : 900 000 kcal pour 100 g (maximum 900)',
            'Banane : 9 500 kcal par portion (maximum 9 000)',
        ], $ecartees);
        $this->assertNull($this->entree($utilisateur, 'Pâte à tartiner'));
        $this->assertNull($this->entree($utilisateur, 'Banane')?->kcal_per_unit);
        $this->assertSame('900.0', $this->entree($utilisateur, 'Huile d\'olive')?->kcal_per_100, '900 kcal/100 ml reste plausible');
    }

    public function test_l_apprentissage_n_ecrit_que_dans_la_table_du_proprietaire_du_repas(): void
    {
        $proprietaire = User::factory()->avecTableReference()->create();
        $autre = User::factory()->avecTableReference()->create();

        ReferenceFoodLearning::apprendre($this->repasAvec($proprietaire, [['label' => 'Banane', 'quantity' => 100, 'unit' => 'g', 'kcal' => 150]]));

        $this->assertSame('119.5', $this->entree($proprietaire, 'Banane')?->kcal_per_100);
        $this->assertSame('89.0', $this->entree($autre, 'Banane')?->kcal_per_100);
    }

    public function test_l_utilisateur_consulte_recherche_corrige_et_supprime_ses_entrees(): void
    {
        $utilisateur = User::factory()->avecTableReference()->create();
        $autre = User::factory()->avecTableReference()->create();
        $this->actingAs($utilisateur);
        $banane = $this->entree($utilisateur, 'Banane');
        $avocat = $this->entree($utilisateur, 'Avocat');

        $this->get('/app/table-reference')->assertOk()->assertSee('Table de référence');

        Livewire::test(ManageReferenceFoods::class)
            ->searchTable('banane')
            ->assertCanSeeTableRecords([$banane])
            ->assertCanNotSeeTableRecords([$avocat, $this->entree($autre, 'Banane')])
            ->callAction(TestAction::make('edit')->table($banane), data: ['kcal_per_100' => 92, 'protein_per_100' => 1.3])
            ->assertHasNoFormErrors()
            ->callAction(TestAction::make('delete')->table($avocat));

        $this->assertSame('92.0', $banane?->refresh()->kcal_per_100);
        $this->assertSame('1.3', $banane->protein_per_100);
        $this->assertModelMissing($avocat);
        $this->assertFalse($utilisateur->can('update', $this->entree($autre, 'Banane')));
    }

    public function test_le_filtre_separe_les_valeurs_pour_100_g_et_par_portion(): void
    {
        $utilisateur = User::factory()->create();
        $this->actingAs($utilisateur);
        $pour100 = ReferenceFood::factory()->for($utilisateur)->create(['label' => 'Riz cuit', 'kcal_per_100' => 130]);
        $parPortion = ReferenceFood::factory()->for($utilisateur)->parPiece(125, '1 pot')->create(['label' => 'Yaourt']);
        $lesDeux = ReferenceFood::factory()->for($utilisateur)->create(['label' => 'Miel', 'kcal_per_100' => 300, 'kcal_per_unit' => 30, 'unit_label' => '1 cc']);

        Livewire::test(ManageReferenceFoods::class)
            ->set('activeTab', 'ma-table')
            ->filterTable('par_portion', true)
            ->assertCanSeeTableRecords([$parPortion, $lesDeux])
            ->assertCanNotSeeTableRecords([$pour100])
            ->filterTable('par_portion', false)
            ->assertCanSeeTableRecords([$pour100, $lesDeux])
            ->assertCanNotSeeTableRecords([$parPortion]);
    }

    /*
     * Scénario: Choisir la table affichée
     *   Étant donné un aliment dans ma table et un autre dans celle d'une autre personne
     *   Quand je cherche un aliment sans rien choisir
     *   Alors je vois ceux des deux tables, chacun avec la couleur et le nom de la sienne
     *   Quand je choisis ma table
     *   Alors je ne vois que mes aliments
     *   Quand je choisis la table officielle
     *   Alors je vois ses aliments, sans les miens
     *   Mais jamais l'aliment de l'autre personne
     */
    public function test_l_utilisateur_affiche_sa_table_la_table_officielle_ou_les_deux(): void
    {
        $utilisateur = User::factory()->create();
        $this->actingAs($utilisateur);
        $mien = ReferenceFood::factory()->for($utilisateur)->create(['label' => 'Comté de Mamie']);
        $autre = ReferenceFood::factory()->create(['label' => 'Comté du voisin']);
        $officiel = ListeAliments::page([OrigineAliment::Officielle], 'comté')->items()[0];
        $this->assertSame('Comté', $officiel->label);

        $page = Livewire::test(ManageReferenceFoods::class)
            ->searchTable('comte')
            ->assertCanSeeTableRecords([$mien, $officiel], inOrder: true)
            ->assertCanNotSeeTableRecords([$autre])
            ->assertSee([OrigineAliment::Personnelle->classe(), OrigineAliment::Officielle->classe()])
            ->assertTableColumnHasDescription('label', 'Ma table', $mien)
            ->assertTableColumnHasDescription('label', 'Table officielle', $officiel);

        $page->set('activeTab', 'ma-table')
            ->assertCanSeeTableRecords([$mien])
            ->assertCanNotSeeTableRecords([$officiel, $autre])
            ->assertDontSee(Ciqual::MENTION)
            ->set('activeTab', 'officielle')
            ->assertCanSeeTableRecords([$officiel])
            ->assertCanNotSeeTableRecords([$mien, $autre])
            ->assertSee(Ciqual::MENTION);
    }

    /*
     * Scénario: Chercher un aliment sans se soucier de son écriture
     *   Étant donné une crêpe, un biscuit à la crêpe et des œufs dans ma table
     *   Quand je cherche ma crêpe sans accent, au pluriel ou en majuscules
     *   Alors je trouve d'abord ma crêpe, puis mon biscuit, puis les crêpes officielles avant les produits qui en contiennent
     *   Et un pluriel trouve un aliment au singulier, et l'inverse
     *   Mais un mot absent des deux tables ne trouve rien
     */
    public function test_la_recherche_ignore_accents_et_pluriels_et_commence_par_ma_table(): void
    {
        $utilisateur = User::factory()->create();
        $this->actingAs($utilisateur);

        foreach (['Biscuit à la crêpe', 'Crêpe de froment', 'Œufs du jardin'] as $nom) {
            ReferenceFood::factory()->for($utilisateur)->create(['label' => $nom]);
        }

        $noms = fn (string $recherche, array $origines = [OrigineAliment::Personnelle, OrigineAliment::Officielle]): array => array_column(ListeAliments::page($origines, $recherche, parPage: 100)->items(), 'label');

        foreach (['crepe', 'crêpes', 'CREPES'] as $recherche) {
            $trouves = $noms($recherche);
            $this->assertSame(['Crêpe de froment', 'Biscuit à la crêpe'], array_slice($trouves, 0, 2));
            $this->assertStringStartsWith('Crêpe', $trouves[2]);
            $this->assertGreaterThan(2, array_search('Biscuit apéritif, crêpe dentelle fourrée, préemballée', $trouves, true));
        }

        $this->assertSame(['Œufs du jardin'], $noms('oeuf', [OrigineAliment::Personnelle]));
        $this->assertSame('Banane, chair sans peau, crue', $noms('bananes')[0]);
        $this->assertContains('Riz blanc, cuit, sans sel ajouté', $noms('cuit, riz'));
        $this->assertSame([], $noms('zzz'));
    }

    /*
     * Scénario: Consulter les glucides, lipides et fibres de la table officielle
     *   Étant donné la table officielle, qui ignore les fibres de certains aliments
     *   Quand je l'affiche
     *   Alors je vois les glucides, lipides et fibres d'un aliment, et je peux trier par fibres
     *   Et une valeur inconnue se distingue de zéro
     *   Mais ces colonnes n'encombrent pas ma propre table, qui n'a pas ces valeurs
     */
    public function test_la_table_officielle_donne_glucides_lipides_et_fibres(): void
    {
        $utilisateur = User::factory()->create();
        $this->actingAs($utilisateur);
        $mien = ReferenceFood::factory()->for($utilisateur)->create(['label' => 'Pâtes de Mamie']);
        $pates = ListeAliments::page([OrigineAliment::Officielle], 'Pâtes sèches, standard, cuites')->items()[0];

        $page = Livewire::test(ManageReferenceFoods::class)
            ->set('activeTab', 'officielle')
            ->searchTable('Pâtes sèches, standard, cuites')
            ->assertTableColumnFormattedStateSet('carb_per_100', '31,4 g', $pates)
            ->assertTableColumnFormattedStateSet('fat_per_100', '1,1 g', $pates)
            ->assertTableColumnFormattedStateSet('fiber_per_100', '2,2 g', $pates)
            ->assertTableColumnHidden('kcal_per_unit');

        $page->set('activeTab', 'les-deux')->searchTable('pâtes')
            ->assertTableColumnVisible('fiber_per_100')
            ->assertTableColumnVisible('kcal_per_unit')
            ->assertTableColumnStateSet('fiber_per_100', null, $mien);

        $page->set('activeTab', 'ma-table')->assertCanSeeTableRecords([$mien])->assertTableColumnHidden('fiber_per_100');

        $fibres = fn (int $numero): array => array_column(ListeAliments::page([OrigineAliment::Officielle], tri: 'fiber_per_100', page: $numero)->items(), 'fiber_per_100');
        $this->assertSame(0.0, $fibres(1)[0]);
        $this->assertNull(collect($fibres(100000))->last());
    }

    /*
     * Scénario: La table officielle ne se modifie pas
     *   Étant donné les deux tables affichées
     *   Alors je peux corriger et supprimer mon aliment
     *   Mais ni corriger ni supprimer un aliment officiel
     */
    public function test_un_aliment_officiel_ne_se_corrige_ni_ne_se_supprime(): void
    {
        $utilisateur = User::factory()->create();
        $this->actingAs($utilisateur);
        $mien = ReferenceFood::factory()->for($utilisateur)->create(['label' => 'Comté de Mamie', 'kcal_per_100' => 400]);
        $officiel = ListeAliments::page([OrigineAliment::Officielle], 'comté')->items()[0];

        $page = Livewire::test(ManageReferenceFoods::class)->searchTable('comté');

        foreach (['edit', 'delete'] as $action) {
            $page->assertActionVisible(TestAction::make($action)->table($mien))
                ->assertActionHidden(TestAction::make($action)->table($officiel));
        }

        $page->callAction(TestAction::make('edit')->table($mien), data: ['kcal_per_100' => 410])->assertHasNoFormErrors();
        $this->assertSame('410.0', $mien->refresh()->kcal_per_100);
        $this->assertSame(1, ReferenceFood::query()->count());
    }

    /*
     * Scénario: Les deux tables se trient et se parcourent ensemble
     *   Étant donné un aliment de ma table plus calorique que tous les autres, et un sans calories pour 100 g
     *   Quand je trie les deux tables par calories décroissantes
     *   Alors mon aliment vient en premier, suivi des aliments officiels
     *   Et l'aliment sans valeur vient en dernier, dans un sens comme dans l'autre
     *   Et une page au-delà de la dernière montre la dernière
     */
    public function test_les_deux_tables_se_trient_et_se_paginent_ensemble(): void
    {
        $utilisateur = User::factory()->create();
        $this->actingAs($utilisateur);
        ReferenceFood::factory()->for($utilisateur)->create(['label' => 'Le plus gras', 'kcal_per_100' => 9999]);
        ReferenceFood::factory()->for($utilisateur)->parPiece()->create(['label' => 'Sans valeur']);
        $toutes = [OrigineAliment::Personnelle, OrigineAliment::Officielle];

        $premiers = ListeAliments::page($toutes, tri: 'kcal_per_100', decroissant: true)->items();
        $this->assertSame('Le plus gras', $premiers[0]->label);
        $this->assertSame(OrigineAliment::Officielle, ListeAliments::origine($premiers[1]));

        foreach ([true, false] as $decroissant) {
            $derniers = ListeAliments::page($toutes, tri: 'kcal_per_100', decroissant: $decroissant, page: 100000);
            $this->assertSame('Sans valeur', collect($derniers->items())->last()->label);
            $this->assertSame($derniers->lastPage(), $derniers->currentPage());
        }

        $this->assertSame(['Sans valeur'], array_column(ListeAliments::page($toutes, parPortion: true)->items(), 'label'));
    }

    public function test_une_entree_exige_une_valeur_et_un_libelle_unique_pour_l_utilisateur(): void
    {
        $this->actingAs(User::factory()->avecTableReference()->create());

        Livewire::test(ManageReferenceFoods::class)
            ->callAction('create', data: ['label' => 'Gâteau basque'])
            ->assertHasFormErrors(['kcal_per_100' => 'required']);

        // même aliment malgré la casse, les accents en majuscule et les espaces
        $epinards = ReferenceFood::factory()->for(Auth::user())->create(['label' => 'Épinards']);

        foreach (['Banane', '  BANANE ', 'épinards'] as $libelle) {
            Livewire::test(ManageReferenceFoods::class)
                ->callAction('create', data: ['label' => $libelle, 'kcal_per_100' => 90])
                ->assertHasFormErrors(['label']);
        }

        Livewire::test(ManageReferenceFoods::class)
            ->callAction(TestAction::make('edit')->table($epinards), data: ['label' => 'ÉPINARDS'])
            ->assertHasNoFormErrors();

        Livewire::test(ManageReferenceFoods::class)
            ->callAction('create', data: ['label' => 'Gâteau basque', 'kcal_per_unit' => 320])
            ->assertHasFormErrors(['unit_label' => 'required_with']);

        Livewire::test(ManageReferenceFoods::class)
            ->callAction('create', data: ['label' => 'Gâteau basque', 'kcal_per_unit' => 320, 'unit_label' => '1 part'])
            ->assertHasNoFormErrors();

        $this->assertSame('320.0', ReferenceFood::query()->where('label', 'Gâteau basque')->value('kcal_per_unit'));
    }
}
