<?php

namespace App\Filament\App\Resources\ReferenceFoods\Pages;

use App\Filament\App\Resources\ReferenceFoods\ReferenceFoodResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ManageRecords;

/**
 * Table de référence : ajout, correction et suppression en fenêtre modale.
 */
class ManageReferenceFoods extends ManageRecords
{
    protected static string $resource = ReferenceFoodResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make()->label('Ajouter un aliment')->createAnother(false),
        ];
    }
}
