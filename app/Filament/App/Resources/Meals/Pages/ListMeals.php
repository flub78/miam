<?php

namespace App\Filament\App\Resources\Meals\Pages;

use App\Filament\App\Resources\Meals\MealResource;
use App\Filament\App\Widgets\BudgetHebdomadaire;
use App\Filament\App\Widgets\CaloriesParJour;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

/**
 * Journal des repas, avec le budget de la semaine et les calories par jour
 * au-dessus de la liste.
 */
class ListMeals extends ListRecords
{
    protected static string $resource = MealResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make()->label('Nouveau repas'),
        ];
    }

    protected function getHeaderWidgets(): array
    {
        return [
            BudgetHebdomadaire::class,
            CaloriesParJour::class,
        ];
    }
}
