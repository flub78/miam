<?php

namespace App\Filament\App\Resources\ReferenceFoods;

use App\Enums\OrigineAliment;
use App\Filament\App\Forms\ChoixCiqual;
use App\Filament\App\Resources\ReferenceFoods\Pages\ManageReferenceFoods;
use App\Models\ReferenceFood;
use App\Services\Ciqual;
use App\Services\ListeAliments;
use App\Services\ReferenceFoodLearning;
use BackedEnum;
use Closure;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Pagination\LengthAwarePaginator;
use UnitEnum;

/**
 * Table de référence calorique de l'utilisateur connecté (FR-22, FR-26) :
 * consultation, correction, suppression, tri et recherche par libellé, avec la
 * table officielle en lecture seule si l'utilisateur la demande (FR-79).
 * Amorcée à la création du compte (FR-27), enrichie par les repas (FR-23, FR-24).
 */
class ReferenceFoodResource extends Resource
{
    protected static ?string $model = ReferenceFood::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedBookOpen;

    protected static string|UnitEnum|null $navigationGroup = 'Alimentation';

    protected static ?string $navigationLabel = 'Table de référence';

    protected static ?string $modelLabel = 'aliment';

    protected static ?string $pluralModelLabel = 'Table de référence';

    protected static ?string $slug = 'table-reference';

    protected static bool $hasTitleCaseModelLabel = false;

    protected static ?int $navigationSort = 2;

    public static function form(Schema $schema): Schema
    {
        $auMoinsUneValeur = fn (Get $get): bool => blank($get('kcal_per_100')) && blank($get('kcal_per_unit'));

        return $schema
            ->columns(['default' => 1, 'md' => 2])
            ->components([
                ChoixCiqual::make()
                    ->label('Remplir depuis la table officielle (facultatif)')
                    ->dehydrated(false)
                    ->live()
                    ->afterStateUpdated(function (mixed $state, Get $get, Set $set): void {
                        $aliment = Ciqual::parCode((string) $state);

                        if ($aliment === null) {
                            return;
                        }

                        $set('kcal_per_100', $aliment['kcal']);
                        $set('protein_per_100', $aliment['proteines']);

                        if (blank($get('label'))) {
                            $set('label', Ciqual::nomEnregistrable($aliment));
                        }
                    })
                    ->columnSpanFull(),
                TextInput::make('label')
                    ->label('Aliment')
                    ->required()
                    ->maxLength(150)
                    ->rules([
                        fn (?ReferenceFood $record): Closure => function (string $attribute, mixed $value, Closure $fail) use ($record): void {
                            $doublon = ReferenceFood::query()
                                ->where('normalized_label', ReferenceFood::normaliser((string) $value))
                                ->when($record !== null, fn (Builder $query): Builder => $query->whereKeyNot($record?->getKey()))
                                ->value('label');

                            if ($doublon !== null) {
                                $fail(sprintf('« %s » est déjà dans votre table (les majuscules et les espaces ne comptent pas) : corrigez l\'entrée existante plutôt que d\'en créer une seconde.', $doublon));
                            }
                        },
                    ])
                    ->columnSpanFull(),
                TextInput::make('kcal_per_100')
                    ->label('Calories pour 100 g ou 100 ml')
                    ->suffix('kcal')
                    ->numeric()
                    ->minValue(0)
                    ->maxValue(ReferenceFoodLearning::MAXIMUM_POUR_100)
                    ->step(0.1)
                    ->required($auMoinsUneValeur)
                    ->validationMessages([
                        'required' => 'Indiquez au moins une valeur : pour 100 g / 100 ml, ou par pièce ou portion.',
                    ]),
                TextInput::make('protein_per_100')
                    ->label('Protéines pour 100 g ou 100 ml')
                    ->suffix('g')
                    ->numeric()
                    ->minValue(0)
                    ->maxValue(ReferenceFoodLearning::PROTEINES_MAXIMUM_POUR_100)
                    ->step(0.1),
                TextInput::make('kcal_per_unit')
                    ->label('Calories par pièce ou portion')
                    ->suffix('kcal')
                    ->numeric()
                    ->minValue(0)
                    ->maxValue(ReferenceFoodLearning::MAXIMUM_PAR_PORTION)
                    ->step(0.1)
                    ->live(onBlur: true),
                TextInput::make('protein_per_unit')
                    ->label('Protéines par pièce ou portion')
                    ->suffix('g')
                    ->numeric()
                    ->minValue(0)
                    ->maxValue(ReferenceFoodLearning::PROTEINES_MAXIMUM_PAR_PORTION)
                    ->step(0.1),
                TextInput::make('unit_label')
                    ->label('Portion de référence')
                    ->placeholder('Ex. : 1 pot, 1 cs, 1 part (~75 g)')
                    ->maxLength(60)
                    ->requiredWith('kcal_per_unit,protein_per_unit')
                    ->validationMessages([
                        'required_with' => 'Précisez la portion à laquelle correspond la valeur par pièce (ex. : 1 pot).',
                    ]),
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->records(fn (ManageReferenceFoods $livewire, ?array $filters, ?string $search, ?string $sortColumn, ?string $sortDirection, int|string $page, int|string $recordsPerPage): LengthAwarePaginator => ListeAliments::page(
                $livewire->origines(),
                (string) $search,
                filled($filters['par_portion']['value'] ?? null) ? (bool) $filters['par_portion']['value'] : null,
                $sortColumn,
                $sortDirection === 'desc',
                (int) $page,
                (int) $recordsPerPage,
            ))
            ->recordClasses(fn (ReferenceFood $aliment): string => ListeAliments::origine($aliment)->classe())
            ->description(fn (ManageReferenceFoods $livewire): ?string => in_array(OrigineAliment::Officielle, $livewire->origines(), true)
                ? 'Table officielle : '.Ciqual::MENTION.', valeurs pour 100 g, non modifiable.'
                : null)
            ->emptyStateHeading(fn (ManageReferenceFoods $livewire): string => $livewire->estFiltree() ? 'Aucun aliment trouvé' : 'Table de référence vide')
            ->emptyStateDescription(fn (ManageReferenceFoods $livewire): string => $livewire->estFiltree()
                ? 'Essayez un nom plus court, un autre filtre, ou l\'onglet « Les deux ».'
                : 'Ajoutez un aliment, ou enregistrez un repas avec des quantités : la table s\'enrichit d\'elle-même.')
            ->columns([
                TextColumn::make('label')
                    ->label('Aliment')
                    ->description(fn (ReferenceFood $aliment, ManageReferenceFoods $livewire): ?string => count($livewire->origines()) > 1 ? ListeAliments::origine($aliment)->libelle() : null)
                    ->searchable()
                    ->sortable()
                    ->wrap(),
                TextColumn::make('kcal_per_100')->label('kcal / 100 g')->numeric(0, ',', ' ')->placeholder('—')->sortable(),
                TextColumn::make('protein_per_100')->label('Protéines / 100 g')->suffix(' g')->numeric(1, ',', ' ')->placeholder('—')->sortable()->visibleFrom('md'),
                self::colonneOfficielle('carb_per_100', 'Glucides'),
                self::colonneOfficielle('fat_per_100', 'Lipides'),
                self::colonneOfficielle('fiber_per_100', 'Fibres'),
                TextColumn::make('kcal_per_unit')
                    ->label('kcal / portion')
                    ->numeric(0, ',', ' ')
                    ->placeholder('—')
                    ->description(fn (ReferenceFood $aliment): ?string => $aliment->unit_label)
                    ->sortable()
                    ->hidden(self::sansMaTable(...)),
                TextColumn::make('protein_per_unit')->label('Protéines / portion')->suffix(' g')->numeric(1, ',', ' ')->placeholder('—')->sortable()->visibleFrom('md')->hidden(self::sansMaTable(...)),
            ])
            ->filters([
                TernaryFilter::make('par_portion')
                    ->label('Type de valeur')
                    ->placeholder('Toutes')
                    ->trueLabel('Par portion')
                    ->falseLabel('Pour 100 g / 100 ml'),
            ])
            ->recordActions([
                EditAction::make()->visible(fn (ReferenceFood $record): bool => $record->exists)->button()->labeledFrom('2xl'),
                DeleteAction::make()->visible(fn (ReferenceFood $record): bool => $record->exists)->button()->labeledFrom('2xl'),
            ]);
    }

    /**
     * Valeur que seule la table officielle donne (FR-80). À côté des colonnes par
     * portion de l'utilisateur, elle attend un grand écran.
     */
    private static function colonneOfficielle(string $nom, string $libelle): TextColumn
    {
        return TextColumn::make($nom)
            ->label($libelle)
            ->suffix(' g')
            ->numeric(1, ',', ' ')
            ->placeholder('—')
            ->sortable()
            ->visible(fn (ManageReferenceFoods $livewire): bool => in_array(OrigineAliment::Officielle, $livewire->origines(), true))
            ->visibleFrom(fn (ManageReferenceFoods $livewire): string => self::sansMaTable($livewire) ? 'md' : '2xl');
    }

    /**
     * Seule la table officielle est affichée : elle n'a pas de valeur par portion.
     */
    private static function sansMaTable(ManageReferenceFoods $livewire): bool
    {
        return ! in_array(OrigineAliment::Personnelle, $livewire->origines(), true);
    }

    public static function getPages(): array
    {
        return [
            'index' => ManageReferenceFoods::route('/'),
        ];
    }
}
