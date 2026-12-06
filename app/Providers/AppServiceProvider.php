<?php

namespace App\Providers;

use App\Models\User;
use Database\Seeders\DonneesDemoSeeder;
use Filament\Facades\Filament;
use Illuminate\Support\ServiceProvider;
use Laraskel\Core\Demo\CatalogueDemo;
use Laraskel\Core\Demo\EntreeDemo;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        $this->inscrireDemo();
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
