<?php

namespace Tests\Feature;

use App\Assistant\AssistantContext;
use App\Models\AcquiredHabitChange;
use App\Models\BodyMeasurement;
use App\Models\Goal;
use App\Models\HabitAnalysis;
use App\Models\Meal;
use App\Models\MealItem;
use App\Models\Profile;
use App\Models\ReferenceFood;
use App\Models\SuspensionPeriod;
use App\Models\User;
use App\Models\WeighIn;
use Illuminate\Support\Carbon;
use Tests\TestCase;

/**
 * Données transmises à l'assistant (FR-45) : celles de l'utilisateur visé
 * seulement, réduites à ce que chaque demande exige.
 */
class AssistantContextTest extends TestCase
{
    private User $utilisateur;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-12-03 13:00');
        $this->utilisateur = User::factory()->create();
    }

    public function test_le_coaching_recoit_des_syntheses_calculees_et_les_derniers_repas(): void
    {
        Profile::factory()->for($this->utilisateur)->create(['birthdate' => '1976-06-01', 'height_cm' => 178, 'allergies' => 'arachides', 'medical_constraints' => null]);
        Goal::factory()->for($this->utilisateur)->create(['effective_from' => '2026-10-01', 'daily_calorie_budget' => 2000]);
        Goal::factory()->for($this->utilisateur)->create(['effective_from' => '2026-11-15', 'daily_calorie_budget' => 1900]);
        // perte régulière de 0,1 kg par jour, soit 0,7 kg par semaine
        foreach (range(0, 34) as $anciennete) {
            WeighIn::factory()->for($this->utilisateur)->create(['measured_on' => Carbon::today()->subDays($anciennete)->toDateString(), 'weight_kg' => 90 + $anciennete / 10, 'body_fat_pct' => null, 'muscle_mass_pct' => null, 'note' => null]);
        }
        $dejeuner = Meal::factory()->for($this->utilisateur)->create(['eaten_at' => '2026-12-03 12:30', 'moment' => 'Déjeuner', 'description' => 'des pâtes', 'estimated_kcal' => 650, 'context_tag' => 'aéroclub']);
        MealItem::factory()->for($dejeuner)->create(['label' => 'Pâtes', 'quantity' => 250, 'unit' => 'g', 'kcal' => 400]);
        MealItem::factory()->for($dejeuner)->create(['label' => 'Sauce', 'quantity' => null, 'unit' => null, 'kcal' => 250]);
        Meal::factory()->for($this->utilisateur)->create(['eaten_at' => '2026-12-02 19:30', 'moment' => 'Dîner', 'description' => 'soupe', 'estimated_kcal' => 450]);
        ReferenceFood::factory()->for($this->utilisateur)->create(['label' => 'Aliment de la table']);
        AcquiredHabitChange::factory()->for($this->utilisateur)->create(['changed_on' => '2026-11-01', 'description' => 'Plus de soda']);
        HabitAnalysis::factory()->for($this->utilisateur)->create(['body' => '## Freins identifiés'."\n\n".'- apéros']);

        $contexte = AssistantContext::depuisConfiguration()->pourCoaching($this->utilisateur);

        $this->assertSame('2026-12-03 13:00', $contexte['maintenant']);
        $this->assertSame(50, $contexte['profil']['age']);
        $this->assertArrayNotHasKey('contraintes_medicales', $contexte['profil'], 'valeur absente omise');
        $this->assertSame(1900, $contexte['objectif_en_vigueur']['budget_kcal_par_jour']);
        $this->assertSame([2000], array_column($contexte['autres_objectifs'], 'budget_kcal_par_jour'));
        $this->assertSame(-0.7, $contexte['poids']['pente_kg_par_semaine_sur_21_jours']);
        $this->assertSame(['2026-12-03' => 90.3, '2026-11-26' => 91.0], array_slice($contexte['poids']['moyenne_mobile_7_jours_kg'], 0, 2));
        $this->assertCount(7, $contexte['poids']['dernieres_pesees']);
        $this->assertSame(['date' => '2026-12-03', 'poids_kg' => 90.0], $contexte['poids']['dernieres_pesees'][0]);
        $this->assertSame([
            'aujourd_hui' => ['consommees' => 650, 'restantes' => 1250],
            'semaine_en_cours' => ['consommees' => 1100, 'budget' => 13300, 'restantes' => 12200],
            'moyenne_des_jours_saisis' => 450,
            'total_par_jour_saisi' => ['2026-12-02' => 450],
        ], $contexte['calories']);
        $this->assertSame([['contexte' => 'aéroclub', 'repas_par_semaine' => 0.1, 'kcal_moyennes_par_repas' => 650, 'ecart_avec_un_repas_sans_contexte' => 200]], $contexte['impact_des_contextes']);
        $this->assertSame([
            ['quand' => '2026-12-03 12:30', 'moment' => 'Déjeuner', 'kcal' => 650, 'contexte' => 'aéroclub', 'contenu' => 'Pâtes (250 g) : 400 kcal ; Sauce : 250 kcal'],
            ['quand' => '2026-12-02 19:30', 'moment' => 'Dîner', 'kcal' => 450, 'contenu' => 'soupe'],
        ], $contexte['derniers_repas']);
        $this->assertSame([['depuis' => '2026-11-01', 'changement' => 'Plus de soda']], $contexte['habitudes_acquises']);
        $this->assertSame('## Freins identifiés'."\n\n".'- apéros', $contexte['analyse_des_habitudes']);
        $this->assertStringNotContainsString('Aliment de la table', (string) json_encode($contexte));
    }

    public function test_le_coaching_recoit_la_derniere_mensuration_et_son_evolution(): void
    {
        // la mesure de juin est trop ancienne pour l'évolution
        foreach (['2026-06-01' => 110, '2026-10-01' => 101.5, '2026-11-01' => 100, '2026-12-01' => 98.5] as $date => $valeur) {
            BodyMeasurement::factory()->for($this->utilisateur)->create(['measured_on' => $date, 'value' => $valeur, 'note' => 'note privée']);
        }

        WeighIn::factory()->for($this->utilisateur)->create(['measured_on' => '2026-12-02', 'body_fat_pct' => 29.5]);
        BodyMeasurement::factory()->create(['measured_on' => '2026-12-03']);
        $contexte = AssistantContext::depuisConfiguration();

        $this->assertSame([
            'tour_de_taille_cm' => ['date' => '2026-12-01', 'valeur' => 98.5, 'ecart' => -3.0, 'ecart_depuis_le' => '2026-10-01'],
            'masse_grasse_pct' => ['date' => '2026-12-02', 'valeur' => 29.5],
        ], $contexte->pourCoaching($this->utilisateur)['mensurations']);
        $this->assertArrayNotHasKey('mensurations', $contexte->pourMenu($this->utilisateur));
    }

    public function test_un_compte_sans_donnees_n_envoie_aucune_rubrique_vide(): void
    {
        HabitAnalysis::factory()->for($this->utilisateur)->create(['body' => HabitAnalysis::MODELE]);

        $contexte = AssistantContext::depuisConfiguration();

        $this->assertSame([
            'maintenant' => '2026-12-03 13:00',
            'calories' => ['aujourd_hui' => ['consommees' => 0], 'semaine_en_cours' => ['consommees' => 0]],
        ], $contexte->pourCoaching($this->utilisateur));
        $this->assertSame([], $contexte->pourMenu($this->utilisateur));
    }

    public function test_les_volumes_sont_bornes_et_les_autres_utilisateurs_ignores(): void
    {
        foreach (range(1, 5) as $jour) {
            WeighIn::factory()->for($this->utilisateur)->create(['measured_on' => "2026-11-2{$jour}", 'weight_kg' => 90 + $jour]);
            Meal::factory()->for($this->utilisateur)->create(['eaten_at' => "2026-11-2{$jour} 12:00"]);
        }

        $autre = User::factory()->create();
        WeighIn::factory()->for($autre)->create(['measured_on' => '2026-12-01', 'weight_kg' => 120]);
        Meal::factory()->for($autre)->create(['eaten_at' => '2026-12-01 12:00', 'estimated_kcal' => 9999, 'context_tag' => 'secret']);
        Goal::factory()->for($autre)->create(['effective_from' => '2026-11-01']);
        SuspensionPeriod::factory()->for($autre)->create(['starts_on' => '2026-11-20', 'ends_on' => '2026-11-26']);
        HabitAnalysis::factory()->for($autre)->create(['body' => 'analyse de l\'autre']);
        ReferenceFood::factory()->for($autre)->create(['label' => 'Riz']);
        $this->actingAs($autre);

        $contexte = new AssistantContext(pesees: 2, repas: 3, aliments: 10);
        $coaching = $contexte->pourCoaching($this->utilisateur);

        $this->assertSame(['2026-11-25', '2026-11-24'], array_column($coaching['poids']['dernieres_pesees'], 'date'));
        $this->assertSame(['2026-11-25 12:00', '2026-11-24 12:00', '2026-11-23 12:00'], array_column($coaching['derniers_repas'], 'quand'));
        $this->assertSame(93.0, $coaching['poids']['moyenne_mobile_7_jours_kg']['2026-11-26'], 'la suspension d\'un autre ne compte pas');
        $this->assertArrayNotHasKey('2026-12-01', $coaching['calories']['total_par_jour_saisi']);
        foreach (['profil', 'objectif_en_vigueur', 'impact_des_contextes', 'suspensions', 'analyse_des_habitudes'] as $rubrique) {
            $this->assertArrayNotHasKey($rubrique, $coaching);
        }
        $this->assertSame([], $contexte->alimentsConnus($this->utilisateur, 'du riz'));
    }

    public function test_le_menu_recoit_les_aliments_frequents_mais_ni_pesees_ni_journal(): void
    {
        Goal::factory()->for($this->utilisateur)->create(['effective_from' => '2026-10-01', 'daily_calorie_budget' => 2000]);
        Goal::factory()->for($this->utilisateur)->create(['effective_from' => '2026-11-15', 'daily_calorie_budget' => 1900]);
        WeighIn::factory()->for($this->utilisateur)->create(['measured_on' => '2026-12-02']);
        foreach (['2026-12-01', '2026-12-02'] as $jour) {
            $repas = Meal::factory()->for($this->utilisateur)->create(['eaten_at' => $jour.' 12:00']);
            MealItem::factory()->for($repas)->create(['label' => 'Yaourt nature']);
        }
        MealItem::factory()->for($repas)->create(['label' => 'Mangé une fois']);

        $contexte = AssistantContext::depuisConfiguration()->pourMenu($this->utilisateur);

        $this->assertSame(['objectif_en_vigueur', 'aliments_frequents'], array_keys($contexte));
        $this->assertSame(1900, $contexte['objectif_en_vigueur']['budget_kcal_par_jour']);
        $this->assertSame(['Yaourt nature'], $contexte['aliments_frequents']);
    }

    public function test_les_aliments_connus_sont_preselectionnes_par_les_mots_de_la_description(): void
    {
        ReferenceFood::factory()->for($this->utilisateur)->create(['label' => 'Pâtes cuites']);
        ReferenceFood::factory()->for($this->utilisateur)->create(['label' => 'Poulet cuit']);
        ReferenceFood::factory()->for($this->utilisateur)->parPiece(80, '1 œuf moyen')->create(['label' => 'Œuf dur']);

        $contexte = AssistantContext::depuisConfiguration();

        $this->assertSame([
            ['nom' => 'Pâtes cuites', 'pour_100' => true, 'cuillere' => false, 'portion' => null],
            ['nom' => 'Œuf dur', 'pour_100' => false, 'cuillere' => false, 'portion' => '1 œuf moyen'],
        ], $contexte->alimentsConnus($this->utilisateur, 'Une assiette de pate bien cuite, 2 oeufs'));
        $this->assertCount(3, $contexte->alimentsConnus($this->utilisateur), 'photo : tous les aliments');
        $this->assertCount(2, (new AssistantContext(pesees: 1, repas: 1, aliments: 2))->alimentsConnus($this->utilisateur));
    }
}
