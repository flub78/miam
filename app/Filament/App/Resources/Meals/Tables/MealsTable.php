<?php

namespace App\Filament\App\Resources\Meals\Tables;

use App\Models\Meal;
use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Notifications\Notification;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\ImageColumn;
use Filament\Tables\Columns\Summarizers\Sum;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Grouping\Group;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Laraskel\Charts\Widgets\Graphique;
use Livewire\Component;

/**
 * Liste des repas groupée par jour, avec le total de chaque jour. Toute
 * suppression rafraîchit les graphiques de la page (FR-32).
 */
class MealsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->defaultSort('eaten_at', 'desc')
            ->defaultGroup(
                Group::make('eaten_at')
                    ->label('Jour')
                    ->getKeyFromRecordUsing(fn (Meal $repas): string => $repas->eaten_at->toDateString())
                    ->getTitleFromRecordUsing(fn (Meal $repas): string => ucfirst($repas->eaten_at->translatedFormat('l j F Y')))
                    ->scopeQueryByKeyUsing(fn (Builder $requete, string $key): Builder => $requete->whereDate('eaten_at', $key))
                    ->orderQueryUsing(fn (Builder $requete, string $direction): Builder => $requete->orderBy('eaten_at', $direction))
                    ->collapsible(),
            )
            ->groupingSettingsHidden()
            ->emptyStateHeading('Aucun repas')
            ->emptyStateDescription('Enregistrez votre premier repas : le budget du jour et les graphiques de calories se calculent à partir d\'eux.')
            ->columns([
                TextColumn::make('eaten_at')
                    ->label('Heure')
                    ->dateTime('H:i')
                    ->sortable()
                    ->description(fn (Meal $repas): string => $repas->moment),
                TextColumn::make('estimated_kcal')
                    ->label('Calories')
                    ->suffix(' kcal')
                    ->numeric(0, ',', ' ')
                    ->sortable()
                    ->summarize(Sum::make()->label('Total')->numeric(0, ',', ' ')->suffix(' kcal')),
                TextColumn::make('description')->label('Description')->limit(60)->wrap()->visibleFrom('md'),
                TextColumn::make('context_tag')->label('Contexte')->badge()->placeholder('—')->visibleFrom('md'),
                ImageColumn::make('photo_path')
                    ->label('Photo')
                    ->disk(Meal::DISQUE_PHOTOS)
                    ->visibility('private')
                    ->square()
                    ->visibleFrom('md'),
            ])
            ->filters([
                SelectFilter::make('context_tag')
                    ->label('Contexte')
                    ->options(fn (): array => Meal::query()->whereNotNull('context_tag')->distinct()->orderBy('context_tag')->pluck('context_tag', 'context_tag')->all()),
                SelectFilter::make('moment')
                    ->label('Moment')
                    ->options(fn (): array => Meal::query()->distinct()->orderBy('moment')->pluck('moment', 'moment')->all()),
            ])
            ->recordActions([
                EditAction::make()->button()->labeledFrom('md'),
                Action::make('retirerPhoto')
                    ->label('Retirer la photo')
                    ->icon(Heroicon::OutlinedPhoto)
                    ->color('gray')
                    ->button()
                    ->labeledFrom('md')
                    ->visible(fn (Meal $repas): bool => $repas->photo_path !== null)
                    ->authorize('update')
                    ->requiresConfirmation()
                    ->modalDescription('La photo est effacée ; le repas et ses calories sont conservés.')
                    ->action(function (Meal $repas): void {
                        $repas->retirerPhoto();
                        Notification::make()->title('Photo retirée')->success()->send();
                    }),
                DeleteAction::make()
                    ->button()
                    ->labeledFrom('md')
                    ->after(fn (Component $livewire) => $livewire->dispatch(Graphique::EVENEMENT_RAFRAICHIR)),
            ]);
    }
}
