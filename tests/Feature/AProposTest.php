<?php

namespace Tests\Feature;

use App\Filament\App\Pages\APropos;
use App\Models\User;
use App\Services\VersionDeployee;
use Filament\Facades\Filament;
use Illuminate\Support\Carbon;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Page « À propos » (FR-73) : version en service, place dans le menu.
 */
class AProposTest extends TestCase
{
    private string $dossier;

    protected function setUp(): void
    {
        parent::setUp();
        $this->dossier = sys_get_temp_dir().'/miam-version-'.uniqid();
        mkdir($this->dossier);
        $this->actingAs(User::factory()->create());
    }

    protected function tearDown(): void
    {
        array_map(unlink(...), glob($this->dossier.'/{,.}[!.]*', GLOB_BRACE) ?: []);
        rmdir($this->dossier);
        parent::tearDown();
    }

    private function deployer(string $contenu): string
    {
        $chemin = $this->dossier.'/'.VersionDeployee::FICHIER;
        file_put_contents($chemin, $contenu);
        touch($chemin, Carbon::parse('2026-12-27 21:49:00', 'UTC')->getTimestamp());

        return $chemin;
    }

    public function test_la_page_affiche_la_date_et_le_commit_deployes(): void
    {
        $this->deployer("application 9ccc76b3ad, laraskel 5859d86c52\n");
        $this->app->setBasePath($this->dossier);

        Livewire::test(APropos::class)
            ->assertSee(['Miam vous aide à suivre votre poids', '27/12/2026 à 22:49', '9ccc76b3ad'])
            ->assertDontSee(['5859d86c52', 'Version de développement']);
    }

    public function test_hors_deploiement_la_page_le_dit(): void
    {
        $this->assertNull(VersionDeployee::lire($this->dossier.'/absent'));
        $this->assertNull(VersionDeployee::lire($this->deployer('contenu inattendu')));

        $this->app->setBasePath($this->dossier);
        Livewire::test(APropos::class)->assertSee('Version de développement');
    }

    public function test_l_entree_est_la_derniere_du_menu(): void
    {
        $this->get('/app/a-propos')->assertOk()->assertSee('À propos');

        $groupes = Filament::getPanel('app')->getNavigation();
        $dernier = collect(end($groupes)->getItems())->last();

        $this->assertSame('À propos', $dernier->getLabel());
    }
}
