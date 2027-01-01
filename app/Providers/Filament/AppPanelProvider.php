<?php

namespace App\Providers\Filament;

use App\Models\User;
use Filament\Actions\Action;
use Filament\Panel;
use Filament\View\PanelsRenderHook;
use Filament\Widgets\AccountWidget;
use Illuminate\Foundation\Vite;
use Illuminate\Support\HtmlString;
use Illuminate\View\View;
use Laraskel\Panel\FournisseurPanneau;
use Laraskel\Users\Filament\Pages\PageProfil;

/**
 * Panel des utilisateurs de miam (`/app`), panel Filament par défaut.
 *
 * Pas de page de connexion Filament : un visiteur non authentifié est renvoyé
 * vers l'écran de connexion Fortify de la brique `laraskel-users` (route
 * `login`), qui refuse explicitement un compte désactivé. Le panel
 * d'administration (`/admin`) est fourni par la brique `laraskel-panel`.
 */
class AppPanelProvider extends FournisseurPanneau
{
    /**
     * Thème Filament des panels /app et /admin, qui applique la charte de resources/css/charte.css.
     */
    public const THEME = 'resources/css/filament/theme.css';

    /**
     * Prise de photo directe, pour les champs qui portent un `BoutonPhoto`.
     */
    public const SCRIPT_PHOTO = 'resources/js/filament/photo.js';

    public function panel(Panel $panel): Panel
    {
        return $this->socle($panel, User::PANEL_UTILISATEUR)
            ->path('app')
            // la recherche de la brique n'est pas proposée ici
            ->globalSearch(false)
            // « Mon profil » est déjà, dans ce menu, le groupe des données de suivi
            ->userMenuItems(['profile' => fn (Action $action): Action => PageProfil::entreeDeMenu()($action)->label('Mon compte')])
            ->default()
            ->brandName('Miam...')
            ->brandLogo(fn (): View => view('filament.logo'))
            ->brandLogoHeight('2.25rem')
            ->viteTheme(self::THEME)
            ->renderHook(PanelsRenderHook::SCRIPTS_AFTER, fn (): HtmlString => app(Vite::class)([self::SCRIPT_PHOTO]))
            ->discoverResources(in: app_path('Filament/App/Resources'), for: 'App\Filament\App\Resources')
            ->discoverPages(in: app_path('Filament/App/Pages'), for: 'App\Filament\App\Pages')
            ->discoverWidgets(in: app_path('Filament/App/Widgets'), for: 'App\Filament\App\Widgets')
            ->widgets([
                AccountWidget::class,
            ]);
    }
}
