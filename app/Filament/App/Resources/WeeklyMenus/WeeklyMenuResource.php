<?php

namespace App\Filament\App\Resources\WeeklyMenus;

use App\Filament\App\Resources\WeeklyMenus\Pages\CreateWeeklyMenu;
use App\Filament\App\Resources\WeeklyMenus\Pages\EditWeeklyMenu;
use App\Filament\App\Resources\WeeklyMenus\Pages\ListWeeklyMenus;
use App\Filament\App\Resources\WeeklyMenus\RelationManagers\MenuItemsRelationManager;
use App\Models\WeeklyMenu;
use BackedEnum;
use Closure;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Textarea;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use UnitEnum;

/**
 * Menus indicatifs de la semaine (FR-52 à FR-55) : un plan, distinct du journal
 * réel. Isolation par le global scope du modèle et `WeeklyMenuPolicy` (FR-5) ;
 * les repas du menu se gèrent dans {@see MenuItemsRelationManager}.
 */
class WeeklyMenuResource extends Resource
{
    protected static ?string $model = WeeklyMenu::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedCalendarDays;

    protected static string|UnitEnum|null $navigationGroup = 'Alimentation';

    protected static ?string $navigationLabel = 'Menus de la semaine';

    protected static ?string $modelLabel = 'menu de la semaine';

    protected static ?string $pluralModelLabel = 'Menus de la semaine';

    protected static ?string $slug = 'menus';

    protected static bool $hasTitleCaseModelLabel = false;

    protected static ?int $navigationSort = 4;

    public static function form(Schema $schema): Schema
    {
        return $schema
            ->columns(1)
            ->components([
                DatePicker::make('week_start')
                    ->label('Semaine')
                    ->helperText('Choisissez n\'importe quel jour : le menu couvre la semaine du lundi au dimanche.')
                    ->default(fn (): string => now()->startOfWeek()->toDateString())
                    ->required()
                    ->rule(fn (?WeeklyMenu $record): Closure => function (string $attribut, mixed $valeur, Closure $echec) use ($record): void {
                        $lundi = self::lundi($valeur);

                        if (WeeklyMenu::query()->whereDate('week_start', $lundi)->when($record !== null, fn (Builder $requete) => $requete->whereKeyNot($record?->getKey()))->exists()) {
                            $echec('Un menu existe déjà pour la semaine du '.Carbon::parse($lundi)->translatedFormat('j F Y').' : ouvrez-le depuis la liste des menus.');
                        }
                    })
                    ->dehydrateStateUsing(fn (mixed $state): string => self::lundi($state)),
                Textarea::make('note')
                    ->label('Note')
                    ->placeholder('Ex. : invités samedi soir, marche du club mercredi')
                    ->rows(2)
                    ->maxLength(2000),
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query): Builder => $query->with('items')) // Filament injecte par nom : $query
            ->defaultSort('week_start', 'desc')
            ->emptyStateHeading('Aucun menu')
            ->emptyStateDescription('Préparez les repas d\'une semaine, vous-même ou avec l\'assistant.')
            ->recordUrl(fn (WeeklyMenu $record): string => self::getUrl('edit', ['record' => $record]))
            ->columns([
                TextColumn::make('week_start')
                    ->label('Semaine')
                    ->formatStateUsing(fn (WeeklyMenu $record): string => $record->libelle())
                    ->sortable(),
                TextColumn::make('nb_repas')
                    ->label('Repas prévus')
                    ->state(fn (WeeklyMenu $record): int => $record->items->count()),
                TextColumn::make('kcal_par_jour')
                    ->label('Moyenne indicative')
                    ->tooltip('Moyenne des jours ayant au moins un repas chiffré, repas libre exclu : un jour incomplet la fait baisser.')
                    ->state(fn (WeeklyMenu $record): ?string => self::moyenneParJour($record))
                    ->placeholder('—'),
                TextColumn::make('note')->label('Note')->limit(60)->visibleFrom('md'),
            ])
            ->recordActions([
                EditAction::make()->label('Ouvrir'),
                DeleteAction::make(),
            ]);
    }

    public static function getRelations(): array
    {
        return [
            MenuItemsRelationManager::class,
        ];
    }

    public static function getPages(): array
    {
        return [
            'index' => ListWeeklyMenus::route('/'),
            'create' => CreateWeeklyMenu::route('/create'),
            'edit' => EditWeeklyMenu::route('/{record}/edit'),
        ];
    }

    /**
     * Lundi de la semaine d'une date (Y-m-d).
     */
    public static function lundi(mixed $date): string
    {
        return Carbon::parse(is_string($date) ? $date : now())->startOfWeek()->toDateString();
    }

    /**
     * Calories indicatives moyennes des jours ayant au moins un repas chiffré,
     * hors repas libre, avec le nombre de ces jours : « 1 850 kcal/j sur 5 j »
     * (un jour incomplet fait baisser la moyenne : le nombre de jours le
     * signale), ou null sans repas chiffré.
     */
    public static function moyenneParJour(WeeklyMenu $menu): ?string
    {
        $quantifies = $menu->items->where('is_free_meal', false)->whereNotNull('indicative_kcal');

        if ($quantifies->isEmpty()) {
            return null;
        }

        $jours = $quantifies->pluck('day')->unique()->count();
        $moyenne = (int) round($quantifies->sum('indicative_kcal') / $jours);

        return number_format($moyenne, 0, ',', "\u{202F}").' kcal/j sur '.$jours.' j';
    }
}
