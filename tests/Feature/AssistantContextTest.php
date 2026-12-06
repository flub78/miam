<?php

namespace Tests\Feature;

use App\Assistant\AssistantContext;
use App\Models\AcquiredHabitChange;
use App\Models\Goal;
use App\Models\HabitAnalysis;
use App\Models\Meal;
use App\Models\MealItem;
use App\Models\Profile;
use App\Models\ReferenceFood;
use App\Models\User;
use App\Models\WeighIn;
use Illuminate\Support\Carbon;
use Tests\TestCase;

/**
 * Contexte transmis à l'assistant (FR-45) : les données de l'utilisateur
 * visé seulement, bornées aux volumes configurés.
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

    public function test_le_contexte_porte_profil_objectifs_pesees_repas_table_et_habitudes(): void
    {
        Profile::factory()->for($this->utilisateur)->create(['birthdate' => '1976-06-01', 'height_cm' => 178, 'allergies' => 'arachides']);
        Goal::factory()->for($this->utilisateur)->create(['effective_from' => '2026-10-01', 'daily_calorie_budget' => 2000]);
        Goal::factory()->for($this->utilisateur)->create(['effective_from' => '2026-11-15', 'daily_calorie_budget' => 1900]);
        WeighIn::factory()->for($this->utilisateur)->create(['measured_on' => '2026-12-02', 'weight_kg' => 91.4]);
        $repas = Meal::factory()->for($this->utilisateur)->create(['eaten_at' => '2026-12-02 12:30', 'moment' => 'Déjeuner', 'estimated_kcal' => 650, 'context_tag' => 'aéroclub']);
        MealItem::factory()->for($repas)->create(['label' => 'Pâtes', 'quantity' => 250, 'unit' => 'g', 'kcal' => 400]);
        ReferenceFood::factory()->for($this->utilisateur)->create(['label' => 'Pâtes cuites', 'kcal_per_100' => 160, 'kcal_per_unit' => null, 'unit_label' => null]);
        AcquiredHabitChange::factory()->for($this->utilisateur)->create(['changed_on' => '2026-11-01', 'description' => 'Plus de soda']);
        HabitAnalysis::factory()->for($this->utilisateur)->create(['body' => '## Freins identifiés'."\n\n".'- apéros']);

        $contexte = AssistantContext::depuisConfiguration()->pour($this->utilisateur);

        $this->assertSame('2026-12-03', $contexte['date_du_jour']);
        $this->assertSame(['age' => 50, 'taille_cm' => 178, 'allergies' => 'arachides'], array_intersect_key((array) $contexte['profil'], array_flip(['age', 'taille_cm', 'allergies'])));
        $this->assertSame([1900, 2000], array_column($contexte['objectifs'], 'budget_kcal_par_jour'), 'objectif en vigueur en tête');
        $this->assertSame(['date' => '2026-12-02', 'poids_kg' => 91.4], $contexte['pesees'][0]);
        $this->assertSame(['quand' => '2026-12-02 12:30', 'moment' => 'Déjeuner', 'kcal' => 650, 'contexte' => 'aéroclub', 'aliments' => ['Pâtes (250 g) : 400 kcal']], array_diff_key($contexte['repas'][0], ['description' => true]));
        $this->assertSame([['aliment' => 'Pâtes cuites', 'kcal_pour_100' => 160.0, 'kcal_par_portion' => null, 'portion' => null]], $contexte['table_reference']);
        $this->assertSame([['depuis' => '2026-11-01', 'changement' => 'Plus de soda']], $contexte['habitudes_acquises']);
        $this->assertSame('## Freins identifiés'."\n\n".'- apéros', $contexte['analyse_des_habitudes']);
    }

    public function test_le_contexte_est_borne_aux_plus_recents_et_ignore_les_autres_utilisateurs(): void
    {
        foreach (range(1, 5) as $jour) {
            WeighIn::factory()->for($this->utilisateur)->create(['measured_on' => "2026-11-0{$jour}", 'weight_kg' => 90 + $jour]);
            Meal::factory()->for($this->utilisateur)->create(['eaten_at' => "2026-11-0{$jour} 12:00"]);
        }

        $autre = User::factory()->create();
        WeighIn::factory()->for($autre)->create(['measured_on' => '2026-12-01', 'weight_kg' => 120]);
        Meal::factory()->for($autre)->create(['eaten_at' => '2026-12-01 12:00']);
        HabitAnalysis::factory()->for($autre)->create(['body' => 'analyse de l\'autre']);
        $this->actingAs($autre);

        $contexte = (new AssistantContext(pesees: 2, repas: 3, aliments: 10))->pour($this->utilisateur);

        $this->assertSame(['2026-11-05', '2026-11-04'], array_column($contexte['pesees'], 'date'));
        $this->assertSame(['2026-11-05 12:00', '2026-11-04 12:00', '2026-11-03 12:00'], array_column($contexte['repas'], 'quand'));
        $this->assertNull($contexte['profil']);
        $this->assertNull($contexte['analyse_des_habitudes']);
    }
}
