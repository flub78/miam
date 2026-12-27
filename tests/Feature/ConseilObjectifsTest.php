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

    public function test_le_conseil_s_affiche_puis_se_reprend_sans_rien_enregistrer(): void
    {
        $modele = Prism::fake([StructuredResponseFake::make()->withStructured(self::reponse())->withUsage(new Usage(800, 120))]);

        Livewire::test(Objectifs::class)
            ->fillForm(['target_weight_kg' => 80, 'target_rate_kg_per_week' => 0.4, 'daily_calorie_budget' => 2000])
            ->callAction(TestAction::make('demanderConseil')->schemaComponent('objectif'))
            ->assertNotified('Conseil reçu')
            ->assertSee(['Ces valeurs préservent vos muscles.', '2 100 kcal', '1 900 kcal', '120 g', '100 g'])
            ->assertSchemaStateSet(['daily_calorie_budget' => 2000, 'calorie_target_kcal' => null])
            ->callAction(TestAction::make('utiliserConseil')->schemaComponent('conseil'))
            ->assertSchemaStateSet(['daily_calorie_budget' => 2100, 'calorie_target_kcal' => 1900, 'protein_target_g' => 120, 'protein_minimum_g' => 100]);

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

    public function test_sans_poids_cible_ou_sans_assistant_l_echec_est_explique(): void
    {
        $demander = TestAction::make('demanderConseil')->schemaComponent('objectif');

        Livewire::test(Objectifs::class)->callAction($demander)->assertNotified('Conseil impossible');

        config(['laraskel-llm.fournisseur' => 'simulation']);
        Livewire::test(Objectifs::class)
            ->fillForm(['target_weight_kg' => 80])
            ->callAction($demander)
            ->assertNotified('Conseil impossible')
            ->assertDontSee('Utiliser ces valeurs');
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
