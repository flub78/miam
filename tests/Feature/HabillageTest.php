<?php

namespace Tests\Feature;

use App\Filament\App\Charte;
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

    /*
     * Scénario: Miam s'installe sur l'écran d'accueil d'un téléphone avec son icône
     *   Étant donné un administrateur
     *   Quand il ouvre la page d'accueil, son tableau de bord ou l'administration
     *   Alors chaque page propose l'icône et la fiche d'installation de Miam
     *   Et l'écran de connexion porte aussi l'icône de Miam
     */
    public function test_les_pages_proposent_des_icones_nettes_pour_l_ecran_d_accueil_d_un_telephone(): void
    {
        $accueil = $this->get('/')->assertOk()->getContent();
        $this->assertStringContainsString('images/icones/miam-192.png', $this->get('/login')->assertOk()->getContent());
        $administrateur = User::factory()->admin()->create();

        foreach (['/' => $accueil, '/app' => null, '/admin/users' => null] as $page => $html) {
            $html ??= $this->actingAs($administrateur)->get($page)->assertOk()->getContent();
            $this->assertMatchesRegularExpression('~rel="apple-touch-icon" href="[^"]+/apple-touch-icon\.png"~', $html, $page);
            $this->assertMatchesRegularExpression('~rel="manifest" href="[^"]+/manifest\.json"~', $html, $page);
        }
    }

    public function test_chaque_icone_declaree_existe_a_la_taille_annoncee(): void
    {
        $manifeste = json_decode((string) file_get_contents(public_path('manifest.json')), true, flags: JSON_THROW_ON_ERROR);
        $icones = [['src' => '/apple-touch-icon.png', 'sizes' => '180x180'], ...$manifeste['icons']];

        foreach ($icones as $icone) {
            [$largeur, $hauteur] = getimagesize(public_path($icone['src']));
            $this->assertSame($icone['sizes'], "{$largeur}x{$hauteur}", $icone['src']);
        }

        $this->assertContains('maskable', array_column($icones, 'purpose'));
    }

    public function test_l_assistant_et_la_saisie_d_un_repas_proposent_l_appareil_photo_du_telephone(): void
    {
        $this->actingAs(User::factory()->create());

        foreach (['/app/assistant', '/app/repas/create'] as $page) {
            $html = $this->get($page)->assertOk()->getContent();

            $this->assertStringContainsString('window.miamPrendrePhoto($el)', $html, $page);
            $this->assertStringContainsString('Prendre une photo', $html, $page);
            $this->assertStringContainsString(AppPanelProvider::SCRIPT_PHOTO, $html, $page);
        }
    }

    public function test_l_ecran_de_connexion_charge_la_charte_apres_le_style_integre_avec_logo_et_nom(): void
    {
        $html = $this->get('/login')->assertOk()->getContent();

        $this->assertStringContainsString('http://vite.test/resources/css/laraskel-users.css', $html);
        $this->assertGreaterThan(strpos($html, '--lu-accent'), strpos($html, 'resources/css/laraskel-users.css'));
        $this->assertStringContainsString('images/logo-miam.svg', $html);
        $this->assertStringContainsString('<span class="lu-brand-name">Miam...</span>', $html);
    }

    /*
     * Scénario: Miam garde son propre accueil
     *   Étant donné un utilisateur de Miam
     *   Quand il ouvre son tableau de bord
     *   Alors « Mon compte », dans le menu utilisateur, mène à son nom, son adresse e-mail et son mot de passe
     *   Et cette page ramène à son tableau de bord
     *   Mais aucune recherche n'est proposée
     *   Et aucun second accueil n'existe
     */
    public function test_miam_garde_son_accueil_et_mene_a_mon_compte(): void
    {
        $this->actingAs(User::factory()->create());

        $this->get('/app')->assertOk()->assertDontSee('fi-global-search', false)->assertSee('href="'.url('/profile').'"', false)->assertSee('Mon compte');
        $this->get('/profile')->assertOk()->assertSee('href="'.url('/app').'"', false);
        $this->get('/dashboard')->assertNotFound();
    }

    public function test_la_page_d_accueil_utilise_le_logo_et_les_jetons_de_la_charte(): void
    {
        $this->get('/')
            ->assertOk()
            ->assertSee('http://vite.test/resources/css/app.css', false)
            ->assertSee('images/logo-miam.svg', false)
            ->assertSee('rounded-carte', false);
    }

    /*
     * Scénario: L'administration a la couleur de la charte
     *   Étant donné la couleur principale de la charte de Miam
     *   Alors l'administration utilise la même
     */
    public function test_la_couleur_du_panel_admin_est_celle_de_la_charte(): void
    {
        $charte = (string) file_get_contents(resource_path('css/charte.css'));

        $this->assertSame(1, preg_match('/--miam-principale:\s*(#[0-9a-f]{6});/i', $charte, $couleur));
        $this->assertSame(strtolower($couleur[1]), strtolower((string) config('laraskel-panel.administration.primary_color')));
    }

    public function test_les_couleurs_des_graphiques_sont_celles_de_la_charte(): void
    {
        $charte = (string) file_get_contents(resource_path('css/charte.css'));

        foreach (['teinte-1' => Charte::TEINTE_1, 'teinte-2' => Charte::TEINTE_2, 'teinte-3' => Charte::TEINTE_3, 'teinte-4' => Charte::TEINTE_4, 'neutre' => Charte::NEUTRE] as $nom => $couleur) {
            $this->assertStringContainsString("--miam-{$nom}-vif: {$couleur};", $charte);
        }
    }

    public function test_le_texte_blanc_reste_lisible_sur_les_degrades(): void
    {
        $charte = (string) file_get_contents(resource_path('css/charte.css'));

        foreach (['teinte-1', 'teinte-2', 'teinte-3', 'teinte-4', 'neutre'] as $nom) {
            $this->assertSame(1, preg_match("/--miam-{$nom}: linear-gradient\(120deg, (#[0-9a-f]{6}), (#[0-9a-f]{6})\);/", $charte, $bouts), "Dégradé {$nom}");

            foreach ([$bouts[1], $bouts[2]] as $couleur) {
                $this->assertGreaterThanOrEqual(4.5, $this->contrasteAvecLeBlanc($couleur), "{$nom} {$couleur}");
            }
        }
    }

    /**
     * Rapport de contraste WCAG entre une couleur hexadécimale et le blanc.
     */
    private function contrasteAvecLeBlanc(string $couleur): float
    {
        [$rouge, $vert, $bleu] = array_map(function (int $canal): float {
            $part = $canal / 255;

            return $part <= 0.04045 ? $part / 12.92 : (($part + 0.055) / 1.055) ** 2.4;
        }, sscanf($couleur, '#%02x%02x%02x'));

        return 1.05 / (0.2126 * $rouge + 0.7152 * $vert + 0.0722 * $bleu + 0.05);
    }
}
