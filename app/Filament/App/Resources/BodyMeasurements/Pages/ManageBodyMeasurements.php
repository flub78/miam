<?php

namespace App\Filament\App\Resources\BodyMeasurements\Pages;

use App\Filament\App\Resources\BodyMeasurements\BodyMeasurementResource;
use App\Filament\App\Widgets\CourbeMasseGrasse;
use App\Filament\App\Widgets\CourbeTourDeTaille;
use Filament\Resources\Pages\ManageRecords;

/**
 * Liste des mensurations sous la courbe du tour de taille, rafraîchie à chaque
 * correction ou suppression (FR-32) ; une création ramène au tableau de bord.
 */
class ManageBodyMeasurements extends ManageRecords
{
    protected static string $resource = BodyMeasurementResource::class;

    protected function getHeaderActions(): array
    {
        return [
            BodyMeasurementResource::actionCreer(),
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
