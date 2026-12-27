<?php

namespace App\Providers\Filament;

use App\Models\User;
use Filament\Http\Middleware\Authenticate;
use Filament\Http\Middleware\AuthenticateSession;
use Filament\Http\Middleware\DisableBladeIconComponents;
use Filament\Http\Middleware\DispatchServingFilamentEvent;
use Filament\Pages\Dashboard;
use Filament\Panel;
use Filament\PanelProvider;
use Filament\View\PanelsRenderHook;
use Filament\Widgets\AccountWidget;
use Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse;
use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Foundation\Vite;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\Support\HtmlString;
use Illuminate\View\Middleware\ShareErrorsFromSession;
use Illuminate\View\View;

/**
 * Panel des utilisateurs de miam (`/app`), panel Filament par défaut.
 *
 * Pas de page de connexion Filament : un visiteur non authentifié est renvoyé
 * vers l'écran de connexion Fortify de la brique `laraskel-users` (route
 * `login`), qui refuse explicitement un compte désactivé. Le panel
 * d'administration (`/admin`) est fourni par la brique.
 */
class AppPanelProvider extends PanelProvider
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
        return $panel
            ->id(User::PANEL_UTILISATEUR)
            ->path('app')
            ->default()
            ->brandName('Miam...')
            ->brandLogo(fn (): View => view('filament.logo'))
            ->brandLogoHeight('2.25rem')
            ->viteTheme(self::THEME)
            ->renderHook(PanelsRenderHook::SCRIPTS_AFTER, fn (): HtmlString => app(Vite::class)([self::SCRIPT_PHOTO]))
            ->discoverResources(in: app_path('Filament/App/Resources'), for: 'App\Filament\App\Resources')
            ->discoverPages(in: app_path('Filament/App/Pages'), for: 'App\Filament\App\Pages')
            ->pages([
                Dashboard::class,
            ])
            ->discoverWidgets(in: app_path('Filament/App/Widgets'), for: 'App\Filament\App\Widgets')
            ->widgets([
                AccountWidget::class,
            ])
            ->middleware([
                EncryptCookies::class,
                AddQueuedCookiesToResponse::class,
                StartSession::class,
                AuthenticateSession::class,
                ShareErrorsFromSession::class,
                PreventRequestForgery::class,
                SubstituteBindings::class,
                DisableBladeIconComponents::class,
                DispatchServingFilamentEvent::class,
            ])
            ->authMiddleware([
                Authenticate::class,
            ]);
    }
}
