<?php

namespace Tests\Feature;

use App\Assistant\AssistantContext;
use App\Filament\App\Resources\JournalEntries\Pages\ManageJournalEntries;
use App\Filament\App\Widgets\Regularite;
use App\Models\JournalEntry;
use App\Models\Meal;
use App\Models\User;
use App\Models\WeighIn;
use Illuminate\Support\Carbon;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Journal de suivi (FR-47, FR-48) et indicateur de régularité (FR-51).
 */
class JournalTest extends TestCase
{
    private User $utilisateur;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-12-01 20:00');
        $this->utilisateur = User::factory()->create();
        $this->actingAs($this->utilisateur);
    }

    public function test_une_entree_saisie_fige_la_regularite_de_sa_semaine(): void
    {
        WeighIn::factory()->for($this->utilisateur)->create(['measured_on' => '2026-11-26']);
        WeighIn::factory()->for(User::factory()->create())->create(['measured_on' => '2026-11-26']);
        Meal::factory()->for($this->utilisateur)->count(2)->create(['eaten_at' => '2026-11-30 12:00']);
        $this->get('/app/journal')->assertOk()->assertSee('Journal vide');

        Livewire::test(ManageJournalEntries::class)
            ->callAction('create', data: ['entered_on' => '2026-12-01', 'body' => "Fruit au goûter\n<b>dès demain</b>"])
            ->assertHasNoFormErrors()
            ->assertSee('1 pesée, 2 repas')
            ->assertDontSeeHtml('<b>dès demain</b>');

        Meal::factory()->for($this->utilisateur)->create(['eaten_at' => '2026-12-01 12:00']);
        $entree = JournalEntry::sole();
        $entree->update(['body' => 'corrigé']);
        $this->assertSame(2, $entree->refresh()->meal_count_7d);

        $entree->update(['entered_on' => '2026-11-26']);
        $this->assertSame([1, 0], [$entree->weigh_in_count_7d, $entree->meal_count_7d]);
    }

    public function test_les_entrees_sont_listees_de_la_plus_recente_a_la_plus_ancienne_sans_celles_des_autres(): void
    {
        $ancienne = JournalEntry::factory()->for($this->utilisateur)->create(['entered_on' => '2026-11-01']);
        $recente = JournalEntry::factory()->for($this->utilisateur)->create(['entered_on' => '2026-11-20']);
        $matin = JournalEntry::factory()->for($this->utilisateur)->create(['entered_on' => '2026-11-10']);
        $soir = JournalEntry::factory()->for($this->utilisateur)->create(['entered_on' => '2026-11-10']);
        $autre = JournalEntry::factory()->create();

        Livewire::test(ManageJournalEntries::class)
            ->assertCanSeeTableRecords([$recente, $soir, $matin, $ancienne], inOrder: true)
            ->assertCanNotSeeTableRecords([$autre]);
    }

    public function test_une_entree_vide_ou_future_est_refusee(): void
    {
        Livewire::test(ManageJournalEntries::class)
            ->callAction('create', data: ['entered_on' => '2026-12-02', 'body' => ''])
            ->assertHasFormErrors(['entered_on', 'body']);

        $this->assertSame(0, JournalEntry::count());
    }

    public function test_l_assistant_recoit_les_dernieres_entrees_de_l_utilisateur(): void
    {
        foreach (range(1, 6) as $jour) {
            JournalEntry::factory()->for($this->utilisateur)->create(['entered_on' => "2026-11-0{$jour}", 'body' => "note {$jour}"]);
        }
        JournalEntry::factory()->create(['entered_on' => '2026-11-30', 'body' => 'privé']);

        $journal = AssistantContext::depuisConfiguration()->pourCoaching($this->utilisateur)['journal_de_suivi'];

        $this->assertSame(['note 6', 'note 5', 'note 4', 'note 3', 'note 2'], array_column($journal, 'texte'));
    }

    public function test_le_tableau_de_bord_signale_une_baisse_de_regularite(): void
    {
        Livewire::test(Regularite::class)->assertSee('après deux semaines de suivi');

        foreach (range(8, 30) as $recul) {
            Meal::factory()->for($this->utilisateur)->count(3)->create(['eaten_at' => today()->subDays($recul)->setTime(12, 0)]);
        }

        Livewire::test(Regularite::class)->assertSee('Baisse marquée : d\'habitude 21 par semaine');
    }
}
