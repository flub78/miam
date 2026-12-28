<?php

namespace App\Filament\App\Resources\WeighIns\Pages;

use App\Filament\App\Resources\WeighIns\WeighInResource;
use App\Filament\App\Widgets\CourbePoids;
use Filament\Resources\Pages\ManageRecords;

/**
 * Liste des pesées avec la courbe de poids au-dessus : chaque correction
 * ou suppression rafraîchit la courbe (FR-32), une création ramène au tableau de bord.
 */
class ManageWeighIns extends ManageRecords
{
    protected static string $resource = WeighInResource::class;

    protected function getHeaderActions(): array
    {
        return [
            WeighInResource::actionCreer(),
        ];
    }

    protected function getHeaderWidgets(): array
    {
        return [
            CourbePoids::class,
        ];
    }
}
