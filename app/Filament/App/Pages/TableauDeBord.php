<?php

namespace App\Filament\App\Pages;

use App\Filament\App\Resources\BodyMeasurements\BodyMeasurementResource;
use App\Filament\App\Resources\Meals\MealResource;
use App\Filament\App\Resources\WeighIns\WeighInResource;
use Filament\Actions\Action;
use Filament\Pages\Dashboard;
use Filament\Support\Icons\Heroicon;

/**
 * Tableau de bord, avec en tête les saisies les plus fréquentes (FR-77) : le repas
 * s'ouvre dans sa page, la pesée et la mensuration en fenêtre modale. Toutes y
 * ramènent une fois enregistrées ; la page rechargée met à jour tous ses encarts.
 */
class TableauDeBord extends Dashboard
{
    protected static ?string $slug = 'dashboard';

    protected function getHeaderActions(): array
    {
        return [
            Action::make('nouveauRepas')
                ->label('Repas')
                ->icon(Heroicon::Plus)
                ->url(MealResource::getUrl('create')),
            WeighInResource::actionCreer()->name('nouvellePesee')->label('Pesée')->icon(Heroicon::Plus),
            BodyMeasurementResource::actionCreer()->name('nouvelleMensuration')->label('Mensuration')->icon(Heroicon::Plus),
        ];
    }
}
