<?php

namespace App\Filament\App\Resources\Meals\Tables;

use App\Enums\FamilleMoment;
use App\Models\Meal;
use App\Services\DailyBalance;
use App\Services\Nombre;
use App\Services\NutrimentsDuRepas;
use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Notifications\Notification;
use Filament\Support\Enums\FontWeight;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\ImageColumn;
use Filament\Tables\Columns\Layout\Split;
use Filament\Tables\Columns\Layout\Stack;
use Filament\Tables\Columns\Layout\View;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Grouping\Group;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Laraskel\Charts\Widgets\Graphique;
use Livewire\Component;

/**
 * Repas en cartes, de la couleur de leur moment, groupés par jour, du plus récent au plus ancien, le total du
 * jour dans le titre du groupe. Toute suppression rafraîchit les graphiques de
 * la page (FR-32).
 */
class MealsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query): Builder => $query->with('items'))
            ->defaultSort('eaten_at', 'desc')
            ->defaultGroup(
                Group::make('eaten_at')
                    ->label('Jour')
                    ->titlePrefixedWithLabel(false)
                    ->getKeyFromRecordUsing(fn (Meal $repas): string => $repas->eaten_at->toDateString())
                    ->getTitleFromRecordUsing(fn (Meal $repas): string => self::titreDuJour($repas))
                    ->scopeQueryByKeyUsing(fn (Builder $query, string $key): Builder => $query->whereDate('eaten_at', $key))
                    ->orderQueryUsing(fn (Builder $query): Builder => $query->orderByDesc('eaten_at'))
                    ->collapsible(),
            )
            ->groupingSettingsHidden()
            ->emptyStateHeading('Aucun repas')
            ->emptyStateDescription('Enregistrez votre premier repas : le budget du jour et les graphiques de calories se calculent à partir d\'eux.')
            ->contentGrid(['default' => 1, 'xl' => 2])
            ->recordClasses(fn (Meal $repas): string => 'miam-carte '.FamilleMoment::duMoment($repas->moment)->classe())
            ->columns([
                Stack::make([
                    Split::make([
                        TextColumn::make('eaten_at')
                            ->label('Heure')
                            ->formatStateUsing(fn (Meal $repas): string => $repas->eaten_at->format('H:i').' '.$repas->moment)
                            ->weight(FontWeight::Bold)
                            ->sortable(),
                        TextColumn::make('estimated_kcal')
                            ->label('Calories')
                            ->suffix(' kcal')
                            ->numeric(0, ',', ' ')
                            ->weight(FontWeight::Bold)
                            ->alignEnd()
                            ->grow(false)
                            ->sortable(),
                    ]),
                    Split::make([
                        TextColumn::make('description')->label('Description')->limit(120)->wrap(),
                        ImageColumn::make('photo_paths')
                            ->label('Photos')
                            ->disk(Meal::DISQUE_PHOTOS)
                            ->visibility('private')
                            ->square()
                            ->stacked()
                            ->limit(3)
                            ->limitedRemainingText()
                            ->grow(false),
                    ]),
                    TextColumn::make('nutriments')
                        ->label('Glucides, lipides et fibres')
                        ->state(fn (Meal $repas): ?string => NutrimentsDuRepas::resume($repas->items)),
                    TextColumn::make('context_tag')->label('Contexte')->badge(),
                    View::make('filament.app.tables.part-du-budget')
                        ->viewData(['part' => fn (Meal $repas): ?int => self::partDuBudget($repas)]),
                ])->space(2),
            ])
            ->filters([
                SelectFilter::make('context_tag')
                    ->label('Contexte')
                    ->options(fn (): array => collect(Meal::contextesConnus())->mapWithKeys(fn (string $contexte): array => [$contexte => $contexte])->all()),
                SelectFilter::make('moment')
                    ->label('Moment')
                    ->options(fn (): array => Meal::query()->distinct()->orderBy('moment')->pluck('moment', 'moment')->all()),
            ])
            ->recordActions([
                EditAction::make()->button()->labeledFrom('md'),
                Action::make('retirerPhotos')
                    ->label(fn (Meal $repas): string => count($repas->photo_paths ?? []) > 1 ? 'Retirer les photos' : 'Retirer la photo')
                    ->icon(Heroicon::OutlinedPhoto)
                    ->color('gray')
                    ->button()
                    ->labeledFrom('md')
                    ->visible(fn (Meal $repas): bool => $repas->photo_paths !== null)
                    ->authorize('update')
                    ->requiresConfirmation()
                    ->modalDescription('Les photos du repas sont effacées ; le repas, ses aliments et ses calories sont conservés. Pour retirer une seule photo avec ses aliments, modifiez le repas.')
                    ->action(function (Meal $repas): void {
                        $repas->retirerPhotos();
                        Notification::make()->title('Photos retirées')->success()->send();
                    }),
                DeleteAction::make()
                    ->button()
                    ->labeledFrom('md')
                    ->after(fn (Component $livewire) => $livewire->dispatch(Graphique::EVENEMENT_RAFRAICHIR)),
            ]);
    }

    /**
     * Titre d'un jour : date et total des calories du jour.
     */
    public static function titreDuJour(Meal $repas): string
    {
        return sprintf(
            '%s — %s kcal',
            ucfirst($repas->eaten_at->translatedFormat('l j F Y')),
            Nombre::entier(self::bilan()->caloriesDuJour($repas->eaten_at)),
        );
    }

    /**
     * Part du budget du jour prise par le repas, en % (100 au plus), `null` sans
     * objectif ce jour-là.
     */
    public static function partDuBudget(Meal $repas): ?int
    {
        $budget = self::bilan()->budgetDuJour($repas->eaten_at);

        return $budget === null || $budget <= 0 ? null : (int) min(100, round(100 * $repas->estimated_kcal / $budget));
    }

    private static function bilan(): DailyBalance
    {
        return once(fn (): DailyBalance => DailyBalance::utilisateurCourant());
    }
}
