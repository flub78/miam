<?php

namespace Tests\Feature;

use App\Models\User;
use Filament\Facades\Filament;
use Illuminate\Support\Arr;
use Tests\TestCase;

/**
 * Vérifie que l'interface présente l'application sous le nom « Miam... ».
 */
class MarqueApplicationTest extends TestCase
{
    public function test_les_panels_affichent_le_nom_miam_avec_les_points_de_suspension(): void
    {
        $this->assertSame('Miam...', Filament::getPanel(User::PANEL_UTILISATEUR)->getBrandName());
        $this->assertSame('Miam... — administration', Filament::getPanel('admin')->getBrandName());
    }

    public function test_la_page_d_accueil_affiche_miam_avec_les_points_de_suspension_par_defaut(): void
    {
        config(['app' => Arr::except(config('app'), 'name')]);

        $response = $this->get('/');

        $response->assertOk();
        $response->assertSee('<title>Miam... — Suivez vos calories', false);
        $response->assertSee('aria-label="Logo Miam..."', false);
        $response->assertSeeInOrder(['text-miam-green">Miam...</span>', '<h1', 'Miam...', '</h1>', '<footer', 'Miam... — suivi de poids'], false);
    }
}
