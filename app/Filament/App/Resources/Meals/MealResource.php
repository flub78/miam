<?php

namespace App\Filament\App\Resources\Meals;

use App\Filament\App\Resources\Meals\Pages\CreateMeal;
use App\Filament\App\Resources\Meals\Pages\EditMeal;
use App\Filament\App\Resources\Meals\Pages\ListMeals;
use App\Filament\App\Resources\Meals\Schemas\MealForm;
use App\Filament\App\Resources\Meals\Tables\MealsTable;
use App\Models\Meal;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use UnitEnum;

/**
 * Journal alimentaire de l'utilisateur connecté (FR-17 à FR-20), saisie
 * manuelle des calories (l'estimation par l'assistant arrive au Lot 4).
 * Isolation par le global scope du modèle et `MealPolicy` (FR-5).
 */
class MealResource extends Resource
{
    protected static ?string $model = Meal::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedCake;

    protected static string|UnitEnum|null $navigationGroup = 'Alimentation';

    protected static ?string $navigationLabel = 'Repas';

    protected static ?string $modelLabel = 'repas';

    protected static ?string $pluralModelLabel = 'Repas';

    protected static ?string $slug = 'repas';

    protected static bool $hasTitleCaseModelLabel = false;

    protected static ?int $navigationSort = 1;

    public static function form(Schema $schema): Schema
    {
        return MealForm::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return MealsTable::configure($table);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListMeals::route('/'),
            'create' => CreateMeal::route('/create'),
            'edit' => EditMeal::route('/{record}/edit'),
        ];
    }
}
