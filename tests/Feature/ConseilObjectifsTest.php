<?php

namespace Tests\Feature;

use App\Assistant\ConseilObjectifs;
use App\Enums\ActivityLevel;
use App\Enums\Sex;
use App\Filament\App\Pages\Objectifs;
use App\Models\Goal;
use App\Models\Meal;
use App\Models\Profile;
use App\Models\User;
use App\Models\WeighIn;
use Filament\Actions\Testing\TestAction;
use Illuminate\Support\Carbon;
use Laraskel\Llm\EchecLlm;
use Laraskel\Llm\Models\EchangeLlm;
use Livewire\Livewire;
use Prism\Prism\Facades\Prism;
use Prism\Prism\Testing\StructuredResponseFake;
use Prism\Prism\ValueObjects\Usage;
use Tests\TestCase;

/**
 * Conseil de l'assistant sur les objectifs (FR-69), avec un fournisseur simulé
 * par `Prism::fake()` : aucun appel réseau.
 *
 * @feature Objectifs
 */
class ConseilObjectifsTest extends TestCase
{
    private User $utilisateur;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-12-03 13:00');
        config(['laraskel-llm.fournisseur' => 'anthropic', 'laraskel-llm.modele' => 'modele-de-test']);

        $this->utilisateur = User::factory()->create();
        Profile::factory()->for($this->utilisateur)->create([
            'birthdate' => '1970-05-12', 'sex' => Sex::Homme, 'height_cm' => 178, 'activity_level' => ActivityLevel::Leger,
        ]);
        WeighIn::factory()->for($this->utilisateur)->create(['measured_on' => '2026-12-02', 'weight_kg' => 92.4]);
        Meal::factory()->for($this->utilisateur)->create(['eaten_at' => '2026-12-02 12:00', 'estimated_kcal' => 1987, 'protein_g' => 87]);
        $this->actingAs($this->utilisateur);
    }

    /**
     * @return array<string, mixed>
     */
    private static function reponse(mixed $budget = 2100, mixed $visees = 1900, mixed $cible = 120, mixed $minimum = 100): array
    {
        return [
            'budget_kcal' => $budget, 'calories_visees_kcal' => $visees,
            'proteines_visees_g' => $cible, 'proteines_minimum_g' => $minimum,
            'explication' => 'Ces valeurs préservent vos muscles.',
        ];
    }

    /*
     * Scénario: Le conseil remplit les champs, sans rien enregistrer
     *   Étant donné un poids cible, un rythme et des valeurs déjà saisies
     *   Quand je demande conseil à l'assistant
     *   Alors ses valeurs remplissent les champs et ses raisons sont affichées
     *   Mais mon rythme reste le mien, et aucun objectif n'est enregistré
     *   Quand je reviens à mes valeurs
     *   Alors les champs retrouvent ce que j'avais saisi
     */
    public function test_le_conseil_remplit_les_champs_sans_rien_enregistrer(): void
    {
        $modele = Prism::fake([StructuredResponseFake::make()->withStructured(self::reponse() + ['rythme_kg_par_semaine' => 1.2])->withUsage(new Usage(800, 120))]);

        Livewire::test(Objectifs::class)
            ->fillForm(['target_weight_kg' => 80, 'target_rate_kg_per_week' => 0.4, 'daily_calorie_budget' => 2000])
            ->callAction(TestAction::make('demanderConseil')->schemaComponent('objectif'))
            ->assertNotified('Conseil reçu')
            ->assertSee('Ces valeurs préservent vos muscles.')
            ->assertSchemaStateSet(['target_rate_kg_per_week' => 0.4, 'daily_calorie_budget' => 2100, 'calorie_target_kcal' => 1900, 'protein_target_g' => 120, 'protein_minimum_g' => 100])
            ->callAction(TestAction::make('revenirAMesValeurs')->schemaComponent('objectif.conseil'))
            ->assertDontSee('Ces valeurs préservent vos muscles.')
            ->assertSchemaStateSet(['daily_calorie_budget' => 2000, 'calorie_target_kcal' => null, 'protein_target_g' => null, 'protein_minimum_g' => null]);

        $this->assertSame(0, Goal::count());
        $this->assertSame(ConseilObjectifs::CAS_USAGE, EchangeLlm::query()->sole()->cas_usage);

        $modele->assertRequest(function (array $requetes): void {
            $envoye = $requetes[0]->prompt().json_encode($requetes[0]->systemPrompts(), JSON_UNESCAPED_UNICODE);
            $this->assertStringContainsString('Il vise 80 kg', $envoye);
            $this->assertStringContainsString('0.4 kg de perte par semaine', $envoye);
            $this->assertStringContainsString('Ne descends jamais sous 1500 kcal', $envoye);
            $this->assertStringContainsString('1987', $envoye);
            $this->assertStringContainsString('87', $envoye);
        });
    }

    /*
     * Scénario: L'assistant propose le rythme que j'ai laissé vide
     *   Étant donné un poids cible sans rythme visé
     *   Quand je demande conseil à l'assistant
     *   Alors il reçoit ma dépense de maintenance et la question du rythme
     *   Et le rythme proposé remplit le champ, d'où un budget calculé
     *   Et je peux enregistrer cet objectif tel quel
     */
    public function test_l_assistant_propose_le_rythme_laisse_vide(): void
    {
        $modele = Prism::fake([StructuredResponseFake::make()->withStructured(self::reponse() + ['rythme_kg_par_semaine' => 0.25])->withUsage(new Usage(800, 120))]);

        Livewire::test(Objectifs::class)
            ->fillForm(['target_weight_kg' => 80, 'target_rate_kg_per_week' => ''])
            ->callAction(TestAction::make('demanderConseil')->schemaComponent('objectif'))
            ->assertSchemaStateSet(['target_rate_kg_per_week' => 0.25, 'daily_calorie_budget' => 2100])
            ->assertSee('− 275 kcal')
            ->call('enregistrer')
            ->assertHasNoFormErrors()
            ->assertDontSee('Ces valeurs préservent vos muscles.');

        $this->assertSame(['0.25', 2100], [Goal::sole()->target_rate_kg_per_week, Goal::sole()->daily_calorie_budget]);
        $modele->assertRequest(function (array $requetes): void {
            $this->assertStringContainsString('à quel rythme', $requetes[0]->prompt());
            $this->assertStringContainsString('maintenance 2422 kcal', $requetes[0]->prompt());
            $this->assertStringNotContainsString('(maintien).', $requetes[0]->prompt());
        });
    }

    /*
     * Scénario: Une valeur déconseillée vide le champ et le dit
     *   Étant donné un minimum de protéines déjà saisi
     *   Quand l'assistant ne conseille aucune valeur pour les protéines
     *   Alors le champ est vidé et la page le signale
     */
    public function test_une_valeur_deconseillee_vide_le_champ_et_le_dit(): void
    {
        Prism::fake([StructuredResponseFake::make()->withStructured(self::reponse(cible: null, minimum: null))->withUsage(new Usage(800, 120))]);

        Livewire::test(Objectifs::class)
            ->fillForm(['target_weight_kg' => 80, 'protein_minimum_g' => 90])
            ->callAction(TestAction::make('demanderConseil')->schemaComponent('objectif'))
            ->assertSchemaStateSet(['protein_minimum_g' => null])
            ->assertSee('Non conseillé, champ vidé : protéines minimum.');
    }

    /*
     * Scénario: Un rythme proposé absent ou excessif est écarté
     *   Étant donné que l'assistant devait proposer un rythme
     *   Quand il n'en donne pas, ou un rythme dangereux
     *   Alors son conseil est refusé
     */
    public function test_un_rythme_propose_inutilisable_est_ecarte(): void
    {
        $refus = 0;

        foreach ([null, 3, -0.5] as $rythme) {
            try {
                ConseilObjectifs::depuisDonnees(self::reponse() + ['rythme_kg_par_semaine' => $rythme], 1500, 'mention', avecRythme: true);
            } catch (EchecLlm) {
                $refus++;
            }
        }

        $this->assertSame(3, $refus);
    }

    /*
     * Scénario: Un conseil impossible est expliqué et ne change rien
     *   Étant donné un poids cible absent, un rythme excessif, ou un assistant non configuré
     *   Quand je demande conseil à l'assistant
     *   Alors un message dit pourquoi, et mes valeurs restent les miennes
     */
    public function test_sans_poids_cible_ou_sans_assistant_l_echec_est_explique(): void
    {
        $demander = TestAction::make('demanderConseil')->schemaComponent('objectif');

        Livewire::test(Objectifs::class)->callAction($demander)->assertNotified('Conseil impossible');

        $modele = Prism::fake([]);
        Livewire::test(Objectifs::class)->fillForm(['target_weight_kg' => 80, 'target_rate_kg_per_week' => 3])->callAction($demander)->assertNotified('Conseil impossible');
        $modele->assertCallCount(0);

        config(['laraskel-llm.fournisseur' => 'simulation']);
        Livewire::test(Objectifs::class)
            ->fillForm(['target_weight_kg' => 80])
            ->callAction($demander)
            ->assertNotified('Conseil impossible')
            ->assertDontSee('Revenir à mes valeurs')
            ->assertSchemaStateSet(['target_weight_kg' => 80, 'calorie_target_kcal' => null]);
    }

    public function test_des_calories_sous_le_minimum_conseille_sont_relevees_et_signalees(): void
    {
        $conseil = ConseilObjectifs::depuisDonnees(self::reponse(budget: 1600, visees: 1300), 1500, 'mention');

        $this->assertSame([1600, 1500], [$conseil->valeurs['daily_calorie_budget'], $conseil->valeurs['calorie_target_kcal']]);
        $this->assertMatchesRegularExpression('/relevé .* 1.500 kcal/u', (string) $conseil->avertissement);
        $this->assertNull(ConseilObjectifs::depuisDonnees(self::reponse(), 1500, 'mention')->avertissement);
    }

    public function test_un_second_niveau_peut_ne_pas_etre_conseille(): void
    {
        $valeurs = ConseilObjectifs::depuisDonnees(self::reponse(visees: null, cible: null, minimum: null), 1500, 'mention')->valeurs;

        $this->assertSame(['daily_calorie_budget' => 2100, 'calorie_target_kcal' => null, 'protein_target_g' => null, 'protein_minimum_g' => null], $valeurs);
    }

    public function test_des_valeurs_incoherentes_sont_ecartees(): void
    {
        $refus = 0;

        foreach ([self::reponse(budget: null), self::reponse(visees: 2200), self::reponse(minimum: 130), self::reponse(budget: 90000), []] as $donnees) {
            try {
                ConseilObjectifs::depuisDonnees($donnees, 1500, 'mention');
            } catch (EchecLlm) {
                $refus++;
            }
        }

        $this->assertSame(5, $refus);
    }
}
