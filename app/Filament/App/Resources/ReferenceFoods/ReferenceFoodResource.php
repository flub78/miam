<?php

namespace App\Filament\App\Resources\ReferenceFoods;

use App\Filament\App\Forms\ChoixCiqual;
use App\Filament\App\Resources\ReferenceFoods\Pages\ManageReferenceFoods;
use App\Models\ReferenceFood;
use App\Services\Ciqual;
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
use UnitEnum;

/**
 * Table de référence calorique de l'utilisateur connecté (FR-22, FR-26) :
 * consultation, correction, suppression, tri et recherche par libellé.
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
            ->defaultSort('label')
            ->emptyStateHeading('Table de référence vide')
            ->emptyStateDescription('Ajoutez un aliment, ou enregistrez un repas avec des quantités : la table s\'enrichit d\'elle-même.')
            ->columns([
                TextColumn::make('label')->label('Aliment')->searchable()->sortable()->wrap(),
                TextColumn::make('kcal_per_100')->label('kcal / 100 g')->numeric(0, ',', ' ')->placeholder('—')->sortable(),
                TextColumn::make('protein_per_100')->label('Protéines / 100 g')->suffix(' g')->numeric(1, ',', ' ')->placeholder('—')->sortable()->visibleFrom('md'),
                TextColumn::make('kcal_per_unit')
                    ->label('kcal / portion')
                    ->numeric(0, ',', ' ')
                    ->placeholder('—')
                    ->description(fn (ReferenceFood $aliment): ?string => $aliment->unit_label)
                    ->sortable(),
                TextColumn::make('protein_per_unit')->label('Protéines / portion')->suffix(' g')->numeric(1, ',', ' ')->placeholder('—')->sortable()->visibleFrom('md'),
            ])
            ->filters([
                TernaryFilter::make('par_portion')
                    ->label('Type de valeur')
                    ->placeholder('Toutes')
                    ->trueLabel('Par portion')
                    ->falseLabel('Pour 100 g / 100 ml')
                    ->queries(
                        true: fn (Builder $query): Builder => $query->whereNotNull('kcal_per_unit'),
                        false: fn (Builder $query): Builder => $query->whereNotNull('kcal_per_100'),
                    ),
            ])
            ->recordActions([
                EditAction::make()->button()->labeledFrom('2xl'),
                DeleteAction::make()->button()->labeledFrom('2xl'),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ManageReferenceFoods::route('/'),
        ];
    }
}
