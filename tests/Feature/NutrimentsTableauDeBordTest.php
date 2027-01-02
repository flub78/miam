<?php

namespace Tests\Feature;

use App\Assistant\AssistantContext;
use App\Enums\Nutriment;
use App\Filament\App\Widgets\Nutriments;
use App\Models\Meal;
use App\Models\ReferenceFood;
use App\Models\SuspensionPeriod;
use App\Models\User;
use App\Services\NutrientIntake;
use Carbon\CarbonImmutable;
use Illuminate\Support\Carbon;
use Laraskel\Charts\Widgets\Graphique;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Protéines, glucides, lipides et fibres sur le tableau de bord et dans le contexte
 * de l'assistant (FR-84, FR-85).
 *
 * @feature Nutriments
 */
class NutrimentsTableauDeBordTest extends TestCase
{
    private User $utilisateur;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2027-01-10 13:00');
        $this->utilisateur = User::factory()->create();
        $this->actingAs($this->utilisateur);
        ReferenceFood::factory()->for($this->utilisateur)->create(['label' => 'Barre maison', 'kcal_per_100' => 400, 'protein_per_100' => 10, 'carb_per_100' => 60, 'fat_per_100' => 12, 'fiber_per_100' => 5]);
    }

    /**
     * Repas d'un seul aliment, aux nutriments notés.
     *
     * @param  array<string, ?float>  $valeurs
     */
    private function detaille(string $quand, array $valeurs = [], ?User $pour = null): Meal
    {
        $repas = Meal::factory()->for($pour ?? $this->utilisateur)->create(['eaten_at' => $quand, 'estimated_kcal' => 500, 'protein_g' => 20]);
        $repas->items()->create($valeurs + ['label' => 'Plat noté', 'kcal' => 500, 'protein_g' => 20, 'carb_g' => 50, 'fat_g' => 15, 'fiber_g' => 8]);

        return $repas;
    }

    private function decrit(string $quand, string $description, int $kcal): Meal
    {
        return Meal::factory()->for($this->utilisateur)->create(['eaten_at' => $quand, 'description' => $description, 'estimated_kcal' => $kcal, 'protein_g' => null]);
    }

    /*
     * Scénario: Les quatre totaux du jour sont affichés ensemble
     *   Étant donné deux repas détaillés aujourd'hui et le repas d'une autre personne
     *   Quand j'ouvre le tableau de bord
     *   Alors je vois le total du jour des fibres, puis des protéines, des glucides et des lipides
     *   Et sans assez de jours complets, aucune moyenne n'est donnée
     */
    public function test_les_quatre_totaux_du_jour_sont_affiches(): void
    {
        $this->detaille('2027-01-10 08:00');
        $this->detaille('2027-01-10 12:00', ['carb_g' => 35, 'fiber_g' => 4]);
        $this->detaille('2027-01-10 12:00', pour: User::factory()->create());

        Livewire::test(Nutriments::class)
            ->assertSeeInOrder(['Fibres', '12 g', 'Protéines', '40 g', 'Glucides', '85 g', 'Lipides', '30 g'])
            ->assertSee('Moyenne : trop peu de jours complets (0 sur 7).')
            ->assertDontSee(['≈', '≥', 'estimé(s)']);
        $this->assertTrue(Nutriments::canView());
    }

    /*
     * Scénario: L'encart n'apparaît pas avant le premier repas
     *   Étant donné un compte sans repas
     *   Alors l'encart des nutriments est absent
     */
    public function test_sans_repas_l_encart_est_absent(): void
    {
        $this->assertFalse(Nutriments::canView());
    }

    /*
     * Scénario: Un ancien repas est estimé d'après sa description
     *   Étant donné un repas décrit aujourd'hui par « barre maison 50g »
     *   Alors ses glucides, lipides et fibres sont estimés et signalés comme tels
     *   Mais le repas lui-même n'est pas modifié
     */
    public function test_un_repas_decrit_est_estime_et_signale(): void
    {
        $repas = $this->decrit('2027-01-10 08:00', 'barre maison 50g', 200);

        Livewire::test(Nutriments::class)->assertSeeInOrder(['Fibres', '≈ 3 g', '1 repas estimé(s).', 'Protéines', '≈ 5 g', 'Glucides', '≈ 30 g', 'Lipides', '≈ 6 g']);
        $this->assertSame(0, $repas->items()->count());
    }

    /*
     * Scénario: Un aliment non reconnu laisse les fibres inconnues
     *   Étant donné un repas décrit, dont Miam ne reconnaît qu'un aliment
     *   Alors ses glucides et lipides sont estimés avec un apport moyen pour le reste
     *   Mais ses fibres sont inconnues, et ne comptent pas pour zéro
     */
    public function test_un_aliment_non_reconnu_laisse_les_fibres_inconnues(): void
    {
        $this->decrit('2027-01-10 08:00', 'barre maison 50g, zorglub', 300);

        // 30 g, et 100 kcal dont 47 % de glucides à 4 kcal par gramme
        Livewire::test(Nutriments::class)->assertSeeInOrder(['Fibres', 'Inconnu', '1 repas aux valeurs incomplètes.', 'Glucides', '≈ 42 g']);
    }

    /*
     * Scénario: Un repas détaillé incomplet donne un minimum
     *   Étant donné un repas avec deux aliments, dont un seul a ses fibres
     *   Alors le total des fibres du jour est affiché comme un minimum
     *   Et ce jour ne compte pas dans la moyenne des fibres
     */
    public function test_un_repas_incomplet_donne_un_minimum(): void
    {
        $this->detaille('2027-01-10 08:00')->items()->create(['label' => 'Zorglub', 'kcal' => 100, 'carb_g' => 10, 'fat_g' => 2]);
        Livewire::test(Nutriments::class)->assertSeeInOrder(['Fibres', '≥ 8 g', 'Glucides', '60 g']);

        $this->travelTo('2027-01-11 13:00');
        $apports = NutrientIntake::parNutriment(CarbonImmutable::today());
        $this->assertSame(0, $apports[Nutriment::Fibres->value]['periode']->moyenneRecente(CarbonImmutable::today())['complets']);
        $this->assertSame(1, $apports[Nutriment::Glucides->value]['periode']->moyenneRecente(CarbonImmutable::today())['complets']);
    }

    /*
     * Scénario: La moyenne ne compte que des jours terminés et complets
     *   Étant donné cinq jours complets, dont un estimé, un jour aux fibres inconnues et un repas aujourd'hui
     *   Alors la moyenne des fibres porte sur les cinq jours et dit qu'un est estimé
     *   Quand deux de ces jours sont en période de suspension
     *   Alors il n'en reste pas assez, et aucune moyenne n'est donnée
     *   Et le total d'aujourd'hui reste affiché
     */
    public function test_la_moyenne_porte_sur_les_jours_complets(): void
    {
        foreach (['04' => 10, '05' => 20, '06' => 10, '07' => 20] as $jour => $fibres) {
            $this->detaille("2027-01-{$jour} 12:00", ['fiber_g' => $fibres]);
        }
        $this->decrit('2027-01-08 12:00', 'barre maison 300g', 1200);
        $this->detaille('2027-01-09 12:00', ['fiber_g' => null]);
        $this->detaille('2027-01-10 08:00', ['fiber_g' => 99]);

        Livewire::test(Nutriments::class)->assertSeeInOrder(['99 g', 'Moyenne : 15 g/jour sur 5 jours complets, dont 1 en partie estimé(s).', 'Protéines']);

        SuspensionPeriod::factory()->for($this->utilisateur)->create(['starts_on' => '2027-01-04', 'ends_on' => '2027-01-05']);
        Livewire::test(Nutriments::class)->assertSeeInOrder(['99 g', 'Moyenne : trop peu de jours complets (3 sur 7).', 'Protéines']);
    }

    /*
     * Scénario: L'encart suit un repas ajouté sur la même page
     *   Étant donné l'encart affiché
     *   Quand un repas est enregistré
     *   Alors les totaux du jour changent sans recharger la page
     */
    public function test_l_encart_suit_un_repas_ajoute(): void
    {
        $this->detaille('2027-01-10 08:00');
        $encart = Livewire::test(Nutriments::class)->assertSeeInOrder(['Fibres', '8 g']);

        $this->detaille('2027-01-10 12:00');
        $encart->dispatch(Graphique::EVENEMENT_RAFRAICHIR)->assertSeeInOrder(['Fibres', '16 g']);
    }

    /*
     * Scénario: L'assistant connaît mes moyennes sans conclure trop vite
     *   Étant donné quatre jours détaillés, dont un seul avec ses fibres
     *   Quand je questionne l'assistant
     *   Alors il reçoit mes moyennes de glucides et de lipides
     *   Mais, pour les fibres, seulement qu'elles sont inconnues faute de jours complets
     *   Et on lui rappelle que je n'ai pas fixé d'objectif pour elles
     */
    public function test_l_assistant_recoit_les_moyennes_et_leurs_limites(): void
    {
        foreach (['05', '06', '07', '08'] as $jour) {
            $this->detaille("2027-01-{$jour} 12:00", $jour === '05' ? [] : ['fiber_g' => null]);
        }

        $contexte = AssistantContext::depuisConfiguration()->pourCoaching($this->utilisateur);

        $this->assertSame(['moyenne_g_par_jour_sur_7_jours' => 50, 'jours_complets' => 4, 'dont_jours_en_partie_estimes' => 0], $contexte['autres_nutriments']['glucides']);
        $this->assertSame(['moyenne' => 'inconnue : trop peu de jours complets', 'jours_complets' => 1], $contexte['autres_nutriments']['fibres']);
        $this->assertStringContainsString('L\'utilisateur n\'a fixé aucun objectif pour eux', view('prompts.dieteticien', ['contexte' => $contexte])->render());
        $this->assertStringNotContainsString('aucun objectif pour eux', view('prompts.dieteticien', ['contexte' => []])->render());
    }
}
