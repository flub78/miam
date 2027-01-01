<?php

namespace App\Providers;

use App\Filament\Admin\AdministrationPlugin;
use App\Models\HabitAnalysis;
use App\Models\User;
use Database\Seeders\DonneesDemoSeeder;
use Filament\Facades\Filament;
use Filament\Support\Facades\FilamentView;
use Filament\View\PanelsRenderHook;
use Illuminate\Support\Facades\Vite;
use Illuminate\Support\HtmlString;
use Illuminate\Support\ServiceProvider;
use Illuminate\View\View;
use Laraskel\Core\Demo\CatalogueDemo;
use Laraskel\Core\Demo\EntreeDemo;
use Laraskel\Markdown\Textes\CatalogueTextes;
use Laraskel\Panel\PanneauAdministration;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->tag([AdministrationPlugin::class], PanneauAdministration::TAG_PLUGINS);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        $this->inscrireDemo();
        HabitAnalysis::declarerTexte($this->app->make(CatalogueTextes::class));
        $this->chargerPolicesDansLesPanels();
        $this->declarerIconesDansLesPanels();
    }

    /**
     * Charge dans les panels Filament (/app et /admin) les polices de la charte,
     * déclarées dans vite.config.js, comme la page d'accueil le fait avec `@fonts`.
     */
    private function chargerPolicesDansLesPanels(): void
    {
        FilamentView::registerRenderHook(PanelsRenderHook::STYLES_AFTER, fn (): HtmlString => Vite::fonts());
    }

    /**
     * Déclare dans les panels Filament les icônes de Miam, y compris celles de
     * l'écran d'accueil des téléphones, comme sur la page d'accueil.
     */
    private function declarerIconesDansLesPanels(): void
    {
        FilamentView::registerRenderHook(PanelsRenderHook::HEAD_END, fn (): View => view('partials.icones'));
    }

    /**
     * Inscrit la démonstration de Miam au catalogue Laraskel : `laraskel:demo`
     * charge alors trois mois de suivi pour le compte utilisateur de démonstration.
     * Le seeder de Miam passe après celui de laraskel-users, qui crée ce compte.
     */
    private function inscrireDemo(): void
    {
        $this->app->make(CatalogueDemo::class)
            ->ajouterSeeder(DonneesDemoSeeder::class)
            ->ajouterEntree(new EntreeDemo(
                brique: 'Miam...',
                titre: 'Tableau de bord',
                description: 'Trois mois de suivi : courbes de poids et d\'IMC, tendance, calories par jour, budget, contextes (compte '.DonneesDemoSeeder::EMAIL.').',
                url: fn (): string => Filament::getPanel(User::PANEL_UTILISATEUR)->getUrl() ?? url('/app'),
                role: 'user',
            ));
    }
}
