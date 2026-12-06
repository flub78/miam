<?php

namespace App\Filament\App\Resources\WeeklyMenus\Pages;

use App\Filament\App\Resources\WeeklyMenus\WeeklyMenuResource;
use App\Models\WeeklyMenu;
use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\EditRecord;

/**
 * Page d'un menu : sa semaine et sa note, puis ses repas (relation manager).
 */
class EditWeeklyMenu extends EditRecord
{
    protected static string $resource = WeeklyMenuResource::class;

    public function getTitle(): string
    {
        /** @var WeeklyMenu $menu */
        $menu = $this->getRecord();

        return 'Menu — '.mb_strtolower($menu->libelle());
    }

    protected function getHeaderActions(): array
    {
        return [
            DeleteAction::make(),
        ];
    }
}
