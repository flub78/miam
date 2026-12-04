<?php

namespace App\Filament\App\Pages;

use App\Models\Meal;
use App\Services\ContextImpact;
use BackedEnum;
use Carbon\CarbonImmutable;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Enums\FiltersLayout;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Laraskel\Charts\Periode;
use UnitEnum;

/**
 * Vue « Contexte » (FR-50) : sur une période choisie, fréquence et impact
 * calorique cumulé des repas par tag de contexte, comparés aux repas sans
 * contexte.
 */
class Contextes extends Page implements HasTable
{
    use InteractsWithTable;

    protected static ?string $slug = 'contextes';

    protected static ?string $title = 'Repas par contexte';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedUserGroup;

    protected static string|UnitEnum|null $navigationGroup = 'Alimentation';

    protected static ?string $navigationLabel = 'Contextes';

    protected static ?int $navigationSort = 3;

    protected string $view = 'filament.app.pages.contextes';

    public function table(Table $table): Table
    {
        return $table
            ->records(function (array $filters): array {
                $periode = Periode::tryFrom((string) ($filters['periode']['value'] ?? '')) ?? Periode::TroisMois;
                $aujourdhui = CarbonImmutable::today();

                // le global scope du modèle restreint aux repas de l'utilisateur (FR-5)
                return ContextImpact::parContexte(Meal::query()->get(), $periode->debut($aujourdhui), $aujourdhui);
            })
            ->paginated(false)
            ->heading('Fréquence et impact calorique par contexte')
            ->description('Comparez la moyenne par repas de chaque contexte à celle de vos repas sans contexte.')
            ->emptyStateHeading('Aucun repas sur la période')
            ->emptyStateDescription('Ajoutez un contexte (ex. « repas amis ») à vos repas pour comparer leur impact.')
            ->filters([
                SelectFilter::make('periode')
                    ->label('Période')
                    ->options(Periode::options())
                    ->default(Periode::TroisMois->value)
                    ->selectablePlaceholder(false),
            ], layout: FiltersLayout::AboveContent)
            ->columns([
                TextColumn::make('contexte')->label('Contexte')->weight('bold')->wrap(),
                TextColumn::make('repas')->label('Repas')->numeric(),
                TextColumn::make('par_semaine')->label('Par semaine')->numeric(1, ',', ' ')->visibleFrom('md'),
                TextColumn::make('total_kcal')->label('Calories cumulées')->numeric(0, ',', ' ')->suffix(' kcal'),
                TextColumn::make('moyenne_kcal')->label('Moyenne par repas')->numeric(0, ',', ' ')->suffix(' kcal')->visibleFrom('md'),
                TextColumn::make('ecart_moyen')
                    ->label('Écart / sans contexte')
                    ->placeholder('—')
                    ->formatStateUsing(fn (int $state): string => ($state > 0 ? '+' : '').number_format($state, 0, ',', ' ').' kcal')
                    ->color(fn (?int $state): string => $state !== null && $state > 0 ? 'danger' : 'success')
                    ->visibleFrom('md'),
            ]);
    }
}
