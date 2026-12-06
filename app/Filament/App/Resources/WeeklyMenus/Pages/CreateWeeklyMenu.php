<?php

namespace App\Filament\App\Resources\WeeklyMenus\Pages;

use App\Filament\App\Resources\WeeklyMenus\WeeklyMenuResource;
use Filament\Resources\Pages\CreateRecord;

/**
 * Création d'un menu : on choisit la semaine, puis on compose ses repas (ou on
 * les fait proposer par l'assistant) sur la page du menu.
 */
class CreateWeeklyMenu extends CreateRecord
{
    protected static string $resource = WeeklyMenuResource::class;

    protected static bool $canCreateAnother = false;

    protected static ?string $title = 'Nouveau menu';
}
