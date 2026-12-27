<?php

namespace App\Filament\App\Resources\BodyMeasurements\Pages;

use App\Filament\App\Resources\BodyMeasurements\BodyMeasurementResource;
use App\Filament\App\Widgets\CourbeMasseGrasse;
use App\Filament\App\Widgets\CourbeTourDeTaille;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ManageRecords;
use Laraskel\Charts\Widgets\Graphique;

/**
 * Liste des mensurations sous la courbe du tour de taille, rafraîchie à chaque
 * écriture (FR-32).
 */
class ManageBodyMeasurements extends ManageRecords
{
    protected static string $resource = BodyMeasurementResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make()
                ->label('Nouvelle mesure')
                ->createAnother(false)
                ->after(fn () => $this->dispatch(Graphique::EVENEMENT_RAFRAICHIR)),
        ];
    }

    protected function getHeaderWidgets(): array
    {
        return [
            CourbeTourDeTaille::class,
            CourbeMasseGrasse::class,
        ];
    }
}
