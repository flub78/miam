<?php

namespace App\Filament\App\Pages;

use App\Services\VersionDeployee;
use BackedEnum;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use UnitEnum;

/**
 * Présentation de Miam et version en service (FR-73), en fin de menu : son
 * groupe, trié après tous les autres, est le dernier.
 */
class APropos extends Page
{
    protected static ?string $slug = 'a-propos';

    protected static ?string $title = 'À propos';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedInformationCircle;

    protected static string|UnitEnum|null $navigationGroup = 'Miam';

    protected static ?string $navigationLabel = 'À propos';

    protected static ?int $navigationSort = 100;

    protected string $view = 'filament.app.pages.a-propos';

    /**
     * @return array<string, mixed>
     */
    protected function getViewData(): array
    {
        return ['version' => VersionDeployee::lire()];
    }
}
