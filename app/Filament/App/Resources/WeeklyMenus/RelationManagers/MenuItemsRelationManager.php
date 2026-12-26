<?php

namespace App\Filament\App\Resources\WeeklyMenus\RelationManagers;

use App\Assistant\PropositionMenu;
use App\Filament\App\Resources\Meals\MealResource;
use App\Models\Meal;
use App\Models\MenuItem;
use App\Models\User;
use App\Models\WeeklyMenu;
use Closure;
use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Grouping\Group;
use Filament\Tables\Table;
use Illuminate\Support\Facades\Auth;
use Laraskel\Llm\EchecLlm;

/**
 * Repas d'un menu de la semaine : saisie (FR-52), repas libre unique et non
 * quantifié (FR-53), proposition par l'assistant (FR-54) et reprise d'un repas
 * comme repas réel (FR-55).
 */
class MenuItemsRelationManager extends RelationManager
{
    protected static string $relationship = 'items';

    protected static ?string $title = 'Repas du menu';

    protected static ?string $modelLabel = 'repas du menu';

    protected static ?string $pluralModelLabel = 'repas du menu';

    public function isReadOnly(): bool
    {
        return false;
    }

    public function form(Schema $schema): Schema
    {
        return $schema
            ->columns(2)
            ->components([
                Select::make('day')
                    ->label('Jour')
                    ->options(MenuItem::JOURS)
                    ->required(),
                TextInput::make('moment')
                    ->label('Moment')
                    ->datalist(Meal::MOMENTS)
                    ->required()
                    ->maxLength(40),
                Textarea::make('description')
                    ->label('Description')
                    ->placeholder('Ex. : filet de poulet 150 g, riz cuit 200 g, haricots verts')
                    ->required()
                    ->maxLength(1000)
                    ->rows(3)
                    ->columnSpanFull(),
                Toggle::make('is_free_meal')
                    ->label('Repas libre')
                    ->helperText('Un par semaine au plus, sans calories prévues.')
                    ->live()
                    ->rule(fn (?MenuItem $record): Closure => function (string $attribut, mixed $valeur, Closure $echec) use ($record): void {
                        $autre = $this->menu()->items()->where('is_free_meal', true)->when($record !== null, fn ($requete) => $requete->whereKeyNot($record?->getKey()))->first();

                        if ($valeur === true && $autre !== null) {
                            $echec('Un seul repas libre par semaine : '.mb_strtolower(MenuItem::JOURS[$autre->day]).' ('.$autre->moment.') l\'est déjà. Retirez-lui d\'abord cette qualité.');
                        }
                    }),
                TextInput::make('indicative_kcal')
                    ->label('Calories indicatives')
                    ->numeric()
                    ->integer()
                    ->minValue(0)
                    ->maxValue(5000)
                    ->suffix('kcal')
                    ->hidden(fn (Get $get): bool => (bool) $get('is_free_meal')),
            ]);
    }

    public function table(Table $table): Table
    {
        return $table
            ->recordTitleAttribute('description')
            ->defaultGroup(Group::make('day')->label('Jour')->titlePrefixedWithLabel(false)->getTitleFromRecordUsing(fn (MenuItem $record): string => MenuItem::JOURS[$record->day].' '.$record->datePrevue()->format('d/m'))->collapsible())
            ->paginated(false)
            ->emptyStateHeading('Aucun repas prévu')
            ->emptyStateDescription('Ajoutez les repas de la semaine, ou demandez une proposition à l\'assistant.')
            ->columns([
                TextColumn::make('moment')->label('Moment'),
                TextColumn::make('description')->label('Description')->wrap(),
                TextColumn::make('indicative_kcal')
                    ->label('Calories')
                    ->state(fn (MenuItem $record): string => $record->is_free_meal ? 'Repas libre' : ($record->indicative_kcal !== null ? $record->indicative_kcal.' kcal' : '—'))
                    ->badge(fn (MenuItem $record): bool => $record->is_free_meal),
            ])
            ->headerActions([
                $this->actionProposer(),
                CreateAction::make()->label('Ajouter un repas')->modalHeading('Ajouter un repas au menu')->createAnother(false),
            ])
            ->recordActions([
                Action::make('reprendre')
                    ->label('Reprendre comme repas')
                    ->tooltip('Enregistrer ce repas dans le journal, en l\'ajustant au besoin')
                    ->icon(Heroicon::OutlinedArrowRightCircle)
                    ->url(fn (MenuItem $record): string => MealResource::getUrl('create', ['repas_du_menu' => $record->getKey()])),
                EditAction::make()->modalHeading('Modifier le repas du menu'),
                DeleteAction::make()->modalHeading('Supprimer le repas du menu'),
            ]);
    }

    /**
     * Proposition du menu par l'assistant (FR-54) : remplace les repas prévus,
     * que l'utilisateur édite ensuite.
     */
    private function actionProposer(): Action
    {
        return Action::make('proposer')
            ->label('Proposer avec l\'assistant')
            ->icon(Heroicon::OutlinedSparkles)
            ->color('gray')
            ->modalHeading('Proposer un menu avec l\'assistant')
            ->modalDescription(fn (): string => 'L\'assistant compose les repas de la semaine selon votre profil, votre objectif, vos préférences et la saison.'
                .($this->menu()->items()->exists() ? ' Les repas déjà prévus seront remplacés.' : ''))
            ->modalSubmitActionLabel('Proposer')
            ->schema([
                Toggle::make('avec_repas_libre')->label('Prévoir un repas libre')->default(true),
                Textarea::make('consignes')
                    ->label('Consignes (facultatif)')
                    ->placeholder('Ex. : poisson deux fois, repas rapides en semaine, invités samedi soir')
                    ->maxLength(1000)
                    ->rows(3),
            ])
            ->action(function (array $data, PropositionMenu $proposition): void {
                $utilisateur = Auth::user();

                try {
                    if (! $utilisateur instanceof User) {
                        throw new EchecLlm('Session expirée : reconnectez-vous pour demander une proposition.');
                    }

                    $propose = $proposition->proposer($utilisateur, $this->menu(), (bool) ($data['avec_repas_libre'] ?? false), $data['consignes'] ?? null);
                } catch (EchecLlm $echec) {
                    Notification::make()->danger()->title('Proposition impossible')->body($echec->getMessage()."\nVous pouvez composer le menu vous-même.")->persistent()->send();

                    return;
                }

                Notification::make()
                    ->status($propose->avertissements === [] ? 'success' : 'warning')
                    ->title($propose->avertissements === [] ? 'Menu proposé' : 'Menu proposé, à ajuster')
                    ->body(implode("\n", [...$propose->avertissements, 'Relisez-le et modifiez les repas qui ne vous conviennent pas. '.$propose->mention]))
                    ->persistent()
                    ->send();
            });
    }

    private function menu(): WeeklyMenu
    {
        /** @var WeeklyMenu $menu */
        $menu = $this->getOwnerRecord();

        return $menu;
    }
}
