<?php

namespace Tests\Feature;

use App\Enums\Nutriment;
use App\Models\Meal;
use App\Models\MealItem;
use App\Models\ReferenceFood;
use App\Models\User;
use App\Services\NutrientEstimator;
use App\Services\NutrientIntake;
use Carbon\CarbonImmutable;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * Protéines estimées des repas enregistrés sans elles (FR-72), et autres nutriments.
 */
class NutrientEstimatorTest extends TestCase
{
    private User $utilisateur;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-12-20 08:00');
        $this->utilisateur = User::factory()->create();
        $this->actingAs($this->utilisateur);
        ReferenceFood::query()->delete(); // table initiale : seules comptent les valeurs posées ici

        foreach ([
            ['label' => 'Pain sportif', 'kcal_per_100' => 300, 'protein_per_100' => 10],
            ['label' => 'Beurre', 'kcal_per_100' => 750, 'protein_per_100' => 1],
            ['label' => 'Poulet rôti', 'kcal_per_100' => 200, 'protein_per_100' => 30],
            ['label' => 'Thé', 'kcal_per_100' => 1, 'protein_per_100' => 0],
            ['label' => 'Œuf au plat', 'kcal_per_unit' => 80, 'protein_per_unit' => 6],
        ] as $entree) {
            ReferenceFood::query()->create($entree);
        }
    }

    private function repas(string $description, int $kcal, string $date = '2026-12-19 12:00'): Meal
    {
        return Meal::factory()->for($this->utilisateur)->create(['eaten_at' => $date, 'description' => $description, 'estimated_kcal' => $kcal, 'protein_g' => null]);
    }

    private function estimer(Meal $repas): ?float
    {
        return new NutrientEstimator(ReferenceFood::query()->get())->estimer($repas->load('items'));
    }

    #[DataProvider('descriptions')]
    public function test_une_description_est_estimee_d_apres_les_tables(string $description, int $kcal, ?float $attendu): void
    {
        $this->assertSame($attendu, $this->estimer($this->repas($description, $kcal)));
    }

    /**
     * @return array<string, array{string, int, ?float}>
     */
    public static function descriptions(): array
    {
        return [
            'masses, aliment sans calories' => ['pain sportif (120g), beurre (~10g), thé', 435, 12.1],
            'nombre de pièces' => ['œufs au plat (2)', 160, 12.0],
            'fraction de pièce' => ['1/2 œuf au plat', 40, 3.0],
            'virgule décimale' => ['pain sportif (2,5 tranches, ~80g)', 240, 8.0],
            'cuillerée' => ['beurre 2 c. à café, pain sportif 100g', 375, 10.1],
            'calories écrites' => ['pain sportif (150 kcal)', 150, 5.0],
            'plat détaillé entre parenthèses' => ['sandwich (pain sportif ~100g, poulet rôti ~50g)', 400, 25.0],
            'table officielle à défaut' => ['lentilles vertes cuites 100g', 127, 10.1],
            'reconnu au-delà des calories notées : réduit' => ['poulet rôti 200g', 200, 30.0],
            'aliment inconnu : le reste des calories' => ['poulet rôti 100g, zorglub 50g', 300, 34.0],
            'trop peu de calories reconnues' => ['pain sportif 20g, zorglub 50g', 500, null],
            'aucune quantité' => ['pain sportif, beurre', 400, null],
            'description vide' => ['', 400, null],
        ];
    }

    public function test_les_lignes_du_repas_priment_sur_sa_description(): void
    {
        $repas = $this->repas('poulet rôti 500g', 460);
        MealItem::factory()->for($repas)->create(['label' => 'Pain sportif', 'quantity' => 100, 'unit' => 'g', 'kcal' => 300, 'protein_g' => null]);
        MealItem::factory()->for($repas)->create(['label' => 'Œuf au plat', 'quantity' => 2, 'unit' => 'pièce', 'kcal' => 160, 'protein_g' => 13]);

        $this->assertSame(23.0, $this->estimer($repas));
    }

    public function test_une_ligne_sans_valeur_pour_son_unite_est_deduite_de_ses_calories(): void
    {
        $repas = $this->repas('', 150);
        MealItem::factory()->for($repas)->create(['label' => 'Pain sportif', 'quantity' => 1, 'unit' => 'portion', 'kcal' => 150, 'protein_g' => null]);

        $this->assertSame(5.0, $this->estimer($repas));
    }

    public function test_un_aliment_de_la_table_sans_proteines_prend_celles_de_la_table_officielle(): void
    {
        ReferenceFood::query()->create(['label' => 'Lentilles vertes cuites', 'kcal_per_100' => 120]);
        $estimateur = new NutrientEstimator(ReferenceFood::query()->get());

        $proposition = $estimateur->proposer('lentilles vertes cuites', 'g');

        $this->assertSame([10.1, true, false], [$proposition['valeur'] ?? null, $proposition['officiel'] ?? null, $proposition['exact'] ?? null]);
        $this->assertNull($estimateur->proposer('lentilles vertes cuites', 'pièce'), 'pas de valeur par pièce');
        $this->assertNull($estimateur->proposer('zorglub', 'g'));
        $this->assertSame(10.1, $this->estimer($this->repas('lentilles vertes cuites 100g', 127)));
    }

    public function test_un_repas_estime_compte_dans_le_jour_sans_etre_modifie(): void
    {
        $repas = $this->repas('pain sportif 100g', 300);
        Meal::factory()->for($this->utilisateur)->create(['eaten_at' => '2026-12-19 20:00', 'protein_g' => 40]);
        $this->repas('repas chez des amis', 900, '2026-12-18 20:00');

        $proteines = NutrientIntake::utilisateurCourant(CarbonImmutable::today());

        $this->assertSame(['total' => 50.0, 'estimes' => 1, 'incomplets' => 0], $proteines->duJour(CarbonImmutable::parse('2026-12-19')));
        $this->assertSame(['moyenne' => 50, 'complets' => 1, 'estimes' => 1, 'incomplets' => 1], $proteines->moyenneRecente(CarbonImmutable::today()));
        $this->assertNull($repas->fresh()?->protein_g);
    }

    public function test_l_estimation_suit_la_table_du_proprietaire_du_repas(): void
    {
        $this->repas('pain sportif 100g', 300);
        $autre = User::factory()->create();
        $autre->referenceFoods()->withoutGlobalScopes()->where('user_id', $autre->id)->delete();

        $this->assertSame(10.0, NutrientEstimator::pourUtilisateur($this->utilisateur)->estimer(Meal::query()->sole()->load('items')));
        $this->assertNotSame(10.0, NutrientEstimator::pourUtilisateur($autre)->estimer(Meal::query()->sole()->load('items')));
    }

    /*
     * Scénario: Chaque nutriment est estimé à part
     *   Étant donné un pain dont je connais les fibres, et un beurre dont je ne les connais pas
     *   Quand les fibres d'un repas de pain sont estimées
     *   Alors elles suivent la quantité de pain
     *   Mais celles d'un repas dont un aliment n'est pas reconnu restent inconnues, alors que ses protéines sont estimées
     */
    public function test_chaque_nutriment_est_estime_a_part(): void
    {
        ReferenceFood::query()->where('label', 'Pain sportif')->update(['fiber_per_100' => 8]);
        $fibres = new NutrientEstimator(ReferenceFood::query()->get(), Nutriment::Fibres);

        $this->assertSame(4.0, $fibres->estimer($this->repas('pain sportif 50g', 150)));

        $incomplet = $this->repas('pain sportif 50g, zorglub 30g', 200);
        $this->assertNull($fibres->estimer($incomplet));
        $this->assertNotNull($this->estimer($incomplet));
    }
}
