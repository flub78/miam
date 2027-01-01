<?php

namespace Tests\Feature;

use App\Models\HabitAnalysis;
use App\Models\User;
use Laraskel\Markdown\Livewire\TexteEditable;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\TestWith;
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

    private function texte(): Testable
    {
        return Livewire::test(TexteEditable::class, ['type' => HabitAnalysis::TEXTE]);
    }

    /**
     * Scénario: commencer son analyse des habitudes
     * Étant donné un utilisateur qui n'a pas encore d'analyse
     * Quand il ouvre la page puis clique sur « Modifier »
     * Alors un plan lui est proposé
     * Et l'analyse est créée à son nom quand il enregistre
     */
    public function test_sans_analyse_un_plan_est_propose_et_l_analyse_creee_a_l_enregistrement(): void
    {
        $this->get('/app/analyse-habitudes')->assertOk()->assertSee('Aucun texte pour l\'instant')->assertSee('Modifier');

        $page = $this->texte()->call('modifier')->assertSet('data.texte', HabitAnalysis::MODELE);
        $this->assertSame(0, HabitAnalysis::query()->count());

        $page->set('data.texte', "## Freins identifiés\n\n- apéros à l'aéroclub")
            ->call('enregistrer')
            ->assertHasNoErrors()
            ->assertSee('Texte enregistré.');

        $analyse = HabitAnalysis::query()->sole();
        $this->assertSame($this->utilisateur->id, $analyse->user_id);
        $this->assertSame("## Freins identifiés\n\n- apéros à l'aéroclub", $analyse->body);
    }

    /**
     * Scénario: relire puis compléter son analyse
     * Étant donné un utilisateur qui a déjà une analyse
     * Quand il ouvre la page
     * Alors il la lit mise en forme, avec la date de sa dernière modification
     * Et quand il la modifie, le même document est mis à jour
     */
    public function test_l_analyse_existante_s_ouvre_en_lecture_et_se_modifie_sans_doublon(): void
    {
        HabitAnalysis::factory()->for($this->utilisateur)->create(['body' => '**première** version']);

        $this->get('/app/analyse-habitudes')->assertOk()->assertSee('<strong>première</strong>', false)->assertSee('Dernière modification');

        $this->texte()
            ->assertSet('edition', false)
            ->call('modifier')
            ->assertSet('data.texte', '**première** version')
            ->set('data.texte', 'deuxième version')
            ->call('enregistrer');

        $this->assertSame(['deuxième version'], HabitAnalysis::query()->pluck('body')->all());
    }

    /**
     * Scénario: l'analyse est privée
     * Étant donné l'analyse d'un autre utilisateur
     * Quand l'utilisateur, même administrateur, ouvre la page et enregistre la sienne
     * Alors il ne voit pas celle de l'autre
     * Et celle de l'autre n'est pas modifiée
     */
    #[TestWith([false])]
    #[TestWith([true])]
    public function test_chacun_ne_voit_et_ne_modifie_que_sa_propre_analyse(bool $administrateur): void
    {
        if ($administrateur) {
            $this->actingAs(User::factory()->admin()->create());
        }

        $autre = HabitAnalysis::factory()->for(User::factory()->create())->create(['body' => 'analyse de l\'autre']);

        Livewire::test(TexteEditable::class, ['type' => HabitAnalysis::TEXTE, 'objet' => $autre->id])
            ->assertDontSee('analyse de l')
            ->call('modifier')
            ->assertSet('data.texte', HabitAnalysis::MODELE)
            ->set('data.texte', 'la mienne')
            ->call('enregistrer');

        $this->assertSame('analyse de l\'autre', $autre->refresh()->body);
        $this->assertSame(2, HabitAnalysis::withoutGlobalScopes()->count());
    }

    /**
     * Scénario: une analyse vide est refusée
     * Étant donné un utilisateur dans l'éditeur de son analyse
     * Quand il enregistre un texte vide
     * Alors l'erreur est indiquée et rien n'est enregistré
     */
    public function test_un_document_vide_est_refuse(): void
    {
        $this->texte()
            ->call('modifier')
            ->set('data.texte', '')
            ->call('enregistrer')
            ->assertHasErrors(['data.texte' => 'required']);

        $this->assertSame(0, HabitAnalysis::query()->count());
    }
}
