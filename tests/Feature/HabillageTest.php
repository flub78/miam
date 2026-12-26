<?php

namespace Tests\Feature;

use App\Models\User;
use App\Providers\Filament\AppPanelProvider;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\Vite;
use Tests\TestCase;

/**
 * Toutes les pages reprennent la charte de resources/css/charte.css : page d'accueil,
 * panels Filament /app et /admin (thème commun), écrans de connexion et de profil
 * de laraskel-users (feuille chargée après leur style intégré).
 */
class HabillageTest extends TestCase
{
    private string $fichierHot;

    protected function setUp(): void
    {
        parent::setUp();
        $this->fichierHot = sys_get_temp_dir().'/miam-hot-'.uniqid();
        file_put_contents($this->fichierHot, 'http://vite.test');
        Vite::useHotFile($this->fichierHot);
    }

    protected function tearDown(): void
    {
        @unlink($this->fichierHot);
        parent::tearDown();
    }

    public function test_les_deux_panels_utilisent_le_theme_commun_et_le_logo_de_la_charte(): void
    {
        foreach ([User::PANEL_UTILISATEUR, 'admin'] as $panel) {
            $this->assertSame(AppPanelProvider::THEME, Filament::getPanel($panel)->getViteTheme(), "Panel {$panel}");
        }

        $this->assertStringContainsString('images/logo-miam.svg', (string) Filament::getPanel(User::PANEL_UTILISATEUR)->getBrandLogo()?->toHtml());
        $this->assertStringContainsString('images/logo-miam.svg', (string) Filament::getPanel('admin')->getBrandLogo());
        $this->assertFileExists(public_path('images/logo-miam.svg'));
    }

    public function test_le_panel_app_charge_le_theme_de_la_charte(): void
    {
        $this->actingAs(User::factory()->create())
            ->get('/app')
            ->assertOk()
            ->assertSee('http://vite.test/'.AppPanelProvider::THEME, false);
    }

    public function test_l_ecran_de_connexion_charge_la_charte_apres_le_style_integre_avec_logo_et_nom(): void
    {
        $html = $this->get('/login')->assertOk()->getContent();

        $this->assertStringContainsString('http://vite.test/resources/css/laraskel-users.css', $html);
        $this->assertGreaterThan(strpos($html, '--lu-accent'), strpos($html, 'resources/css/laraskel-users.css'));
        $this->assertStringContainsString('images/logo-miam.svg', $html);
        $this->assertStringContainsString('<span class="lu-brand-name">Miam...</span>', $html);
    }

    public function test_la_page_d_accueil_utilise_le_logo_et_les_jetons_de_la_charte(): void
    {
        $this->get('/')
            ->assertOk()
            ->assertSee('http://vite.test/resources/css/app.css', false)
            ->assertSee('images/logo-miam.svg', false)
            ->assertSee('rounded-carte', false);
    }

    public function test_la_couleur_du_panel_admin_est_celle_de_la_charte(): void
    {
        $charte = (string) file_get_contents(resource_path('css/charte.css'));

        $this->assertSame(1, preg_match('/--miam-principale:\s*(#[0-9a-f]{6});/i', $charte, $couleur));
        $this->assertSame(strtolower($couleur[1]), strtolower((string) config('laraskel-users.admin_panel.primary_color')));
    }
}
