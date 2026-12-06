<?php

namespace Tests\Feature;

use App\Filament\App\Pages\AnalyseHabitudes;
use App\Models\HabitAnalysis;
use App\Models\User;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Analyse des habitudes (FR-49) : document vivant unique par utilisateur,
 * isolé des autres comptes (FR-5).
 */
class AnalyseHabitudesTest extends TestCase
{
    private User $utilisateur;

    protected function setUp(): void
    {
        parent::setUp();
        $this->utilisateur = User::factory()->create();
        $this->actingAs($this->utilisateur);
    }

    public function test_sans_analyse_la_page_propose_un_plan_puis_la_cree_a_l_enregistrement(): void
    {
        $this->get('/app/analyse-habitudes')->assertOk()->assertSee('Pas encore enregistrée');

        Livewire::test(AnalyseHabitudes::class)
            ->assertSet('data.body', HabitAnalysis::MODELE)
            ->fillForm(['body' => "## Freins identifiés\n\n- apéros à l'aéroclub"])
            ->call('enregistrer')
            ->assertHasNoFormErrors()
            ->assertNotified('Analyse des habitudes enregistrée');

        $analyse = HabitAnalysis::query()->sole();
        $this->assertSame($this->utilisateur->id, $analyse->user_id);
        $this->assertSame("## Freins identifiés\n\n- apéros à l'aéroclub", $analyse->body);
    }

    public function test_l_analyse_existante_est_modifiee_sans_doublon(): void
    {
        HabitAnalysis::factory()->for($this->utilisateur)->create(['body' => 'première version']);

        Livewire::test(AnalyseHabitudes::class)
            ->assertSet('data.body', 'première version')
            ->assertSee('Dernière mise à jour')
            ->fillForm(['body' => 'deuxième version'])
            ->call('enregistrer');

        $this->assertSame(['deuxième version'], HabitAnalysis::query()->pluck('body')->all());
    }

    public function test_chacun_ne_voit_et_ne_modifie_que_sa_propre_analyse(): void
    {
        $autre = HabitAnalysis::factory()->for(User::factory()->create())->create(['body' => 'analyse de l\'autre']);

        Livewire::test(AnalyseHabitudes::class)
            ->assertSet('data.body', HabitAnalysis::MODELE)
            ->fillForm(['body' => 'la mienne'])
            ->call('enregistrer');

        $this->assertSame('analyse de l\'autre', $autre->refresh()->body);
        $this->assertSame(2, HabitAnalysis::withoutGlobalScopes()->count());
    }

    public function test_un_document_vide_est_refuse(): void
    {
        Livewire::test(AnalyseHabitudes::class)
            ->fillForm(['body' => ''])
            ->call('enregistrer')
            ->assertHasFormErrors(['body' => 'required']);

        $this->assertSame(0, HabitAnalysis::query()->count());
    }
}
