<?php

namespace App\Filament\App\Resources\Meals\Pages;

use App\Filament\App\Resources\Meals\MealResource;
use App\Models\Meal;
use App\Services\MealRecorder;
use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\EditRecord;

/**
 * Correction d'un repas (FR-20) ; mêmes effets qu'à la création.
 */
class EditMeal extends EditRecord
{
    protected static string $resource = MealResource::class;

    protected static ?string $title = 'Corriger le repas';

    protected function getHeaderActions(): array
    {
        return [
            DeleteAction::make(),
        ];
    }

    protected function afterSave(): void
    {
        /** @var Meal $repas */
        $repas = $this->getRecord();
        MealRecorder::finaliser($repas);
    }

    protected function getRedirectUrl(): string
    {
        return $this->getResource()::getUrl('index');
    }
}
