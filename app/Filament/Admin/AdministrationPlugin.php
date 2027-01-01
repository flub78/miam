<?php

namespace App\Filament\Admin;

use App\Filament\Admin\Pages\TestEmail;
use Filament\Contracts\Plugin;
use Filament\Panel;

/**
 * Pages de Miam ajoutées au panel d'administration, fourni par laraskel-panel
 * (tag `PanneauAdministration::TAG_PLUGINS`).
 */
class AdministrationPlugin implements Plugin
{
    public function getId(): string
    {
        return 'miam-administration';
    }

    public function register(Panel $panel): void
    {
        $panel->pages([TestEmail::class]);
    }

    public function boot(Panel $panel): void {}
}
