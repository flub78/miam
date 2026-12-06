<?php

namespace App\Filament\App\Resources\Meals\Pages;

use App\Filament\App\Resources\Meals\MealResource;
use App\Models\Meal;
use App\Services\MealRecorder;
use Filament\Resources\Pages\CreateRecord;

/**
 * Enregistrement d'un repas : le total suit les aliments détaillés et la table
 * de référence apprend des quantités précises (FR-23, FR-24).
 */
class CreateMeal extends CreateRecord
{
    protected static string $resource = MealResource::class;

    protected static bool $canCreateAnother = false;

    protected static ?string $title = 'Nouveau repas';

    protected function afterCreate(): void
    {
        /** @var Meal $repas */
        $repas = $this->getRecord();
        MealResource::signalerLignesEcartees(MealRecorder::finaliser($repas));
    }

    protected function getRedirectUrl(): string
    {
        return $this->getResource()::getUrl('index');
    }
}
