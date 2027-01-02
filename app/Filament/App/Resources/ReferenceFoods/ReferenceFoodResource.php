<?php

namespace App\Filament\App\Resources\ReferenceFoods;

use App\Enums\Nutriment;
use App\Enums\OrigineAliment;
use App\Filament\App\Forms\ChoixCiqual;
use App\Filament\App\Resources\ReferenceFoods\Pages\ManageReferenceFoods;
use App\Models\FoodBarcode;
use App\Models\ReferenceFood;
use App\Services\Ciqual;
use App\Services\CodeProduit;
use App\Services\ListeAliments;
use App\Services\Nombre;
use App\Services\ReferenceFoodLearning;
use BackedEnum;
use Closure;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\TagsInput;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Component;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Arr;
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
        return $schema
            ->columns(['default' => 1, 'md' => 2])
            ->components([...self::champs(), self::champCodes()]);
    }

    /**
     * Champs d'un aliment, partagés avec l'ajout d'un produit scanné.
     *
     * @return list<Component>
     */
    public static function champs(): array
    {
        $auMoinsUneValeur = fn (Get $get): bool => blank($get('kcal_per_100')) && blank($get('kcal_per_unit'));

        return [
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

                    foreach (Nutriment::deduits() as $nutriment) {
                        $set($nutriment->pour100(), $aliment[$nutriment->cleOfficielle()]);
                    }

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
                ->step(0.1)
                ->rules([self::totalPossible(Nutriment::Proteines)]),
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
                ->requiredWith('kcal_per_unit,protein_per_unit,carb_per_unit,fat_per_unit,fiber_per_unit')
                ->validationMessages([
                    'required_with' => 'Précisez la portion à laquelle correspond la valeur par pièce (ex. : 1 pot).',
                ]),
            Section::make('Glucides, lipides et fibres')
                ->description('Facultatif. Laissez vide une valeur que vous ne connaissez pas : elle ne compte pas pour zéro.')
                ->collapsible()
                ->collapsed(fn (?ReferenceFood $record): bool => $record === null)
                ->columns(['default' => 1, 'md' => 3])
                ->columnSpanFull()
                ->schema([
                    ...array_map(fn (Nutriment $nutriment): TextInput => self::champNutriment($nutriment->pour100(), $nutriment->libelle().' pour 100 g ou 100 ml', ReferenceFoodLearning::PROTEINES_MAXIMUM_POUR_100)->rules([self::totalPossible($nutriment)]), Nutriment::deduits()),
                    ...array_map(fn (Nutriment $nutriment): TextInput => self::champNutriment($nutriment->parPortion(), $nutriment->libelle().' par pièce ou portion', ReferenceFoodLearning::PROTEINES_MAXIMUM_PAR_PORTION), Nutriment::deduits()),
                ]),
        ];
    }

    /**
     * Codes-barres associés à l'aliment (FR-87), ajoutés en scannant ou ici ; en retirer
     * un corrige une mauvaise association.
     */
    private static function champCodes(): TagsInput
    {
        return TagsInput::make('codes')
            ->label('Codes-barres')
            ->placeholder('Ajouter un code')
            ->helperText('Facultatif : pour retrouver l\'aliment en scannant son emballage.')
            ->columnSpanFull()
            ->dehydrated(false)
            ->afterStateHydrated(fn (TagsInput $component, ?ReferenceFood $record) => $component->state($record?->barcodes()->orderBy('id')->pluck('code')->all() ?? []))
            ->rules([
                fn (?ReferenceFood $record): Closure => function (string $attribute, mixed $value, Closure $fail) use ($record): void {
                    foreach (Arr::wrap($value) as $texte) {
                        $code = CodeProduit::lire((string) $texte);

                        if ($code === null) {
                            $fail(sprintf('« %s » n\'est pas un code-barres valide : recopiez les 8, 12 ou 13 chiffres sous les barres.', $texte));

                            continue;
                        }

                        $autre = FoodBarcode::aliment($code);

                        if ($autre !== null && ! $autre->is($record)) {
                            $fail(sprintf('Le code %s est déjà celui de « %s » : retirez-le d\'abord de cet aliment.', $code, $autre->label));
                        }
                    }
                },
            ])
            ->saveRelationshipsUsing(function (ReferenceFood $record, ?array $state): void {
                $codes = array_values(array_unique(array_filter(array_map(fn (mixed $texte): ?string => CodeProduit::lire((string) $texte), $state ?? []))));
                $record->barcodes()->whereNotIn('code', $codes)->delete();

                foreach ($codes as $code) {
                    $record->barcodes()->firstOrCreate(['code' => $code]);
                }
            });
    }

    private static function champNutriment(string $nom, string $libelle, int $maximum): TextInput
    {
        return TextInput::make($nom)
            ->label($libelle)
            ->suffix('g')
            ->numeric()
            ->minValue(0)
            ->maxValue($maximum)
            ->step(0.1);
    }

    /**
     * Refuse un aliment dont les nutriments dépassent son propre poids. Un champ vide
     * n'est pas contrôlé : la règle est sur les quatre, et seul le premier rempli la signale.
     *
     * @return Closure(Get): Closure
     */
    private static function totalPossible(Nutriment $champ): Closure
    {
        return fn (Get $get): Closure => function (string $attribute, mixed $value, Closure $fail) use ($get, $champ): void {
            $premier = array_find(Nutriment::cases(), fn (Nutriment $nutriment): bool => filled($get($nutriment->pour100())));
            $total = array_sum(array_map(fn (Nutriment $nutriment): float => (float) $get($nutriment->pour100()), Nutriment::cases()));

            if ($champ === $premier && $total > ReferenceFoodLearning::NUTRIMENTS_MAXIMUM_POUR_100) {
                $fail(sprintf('Protéines, glucides, lipides et fibres font %s g pour 100 g d\'aliment : c\'est impossible. Vérifiez ces quatre valeurs.', Nombre::decimal($total)));
            }
        };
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
            ->description(fn (ManageReferenceFoods $livewire): string => in_array(OrigineAliment::Officielle, $livewire->origines(), true)
                ? 'Table officielle : '.Ciqual::MENTION.', valeurs pour 100 g, non modifiable.'
                : 'Glucides, lipides et fibres sont affichés pour 100 g, sur grand écran.')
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
                self::colonneNutriment(Nutriment::Glucides),
                self::colonneNutriment(Nutriment::Lipides),
                self::colonneNutriment(Nutriment::Fibres),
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
     * Glucides, lipides ou fibres pour 100 g (FR-80, FR-81). À côté des colonnes par
     * portion de l'utilisateur, la colonne attend un grand écran.
     */
    private static function colonneNutriment(Nutriment $nutriment): TextColumn
    {
        return TextColumn::make($nutriment->pour100())
            ->label($nutriment->libelle())
            ->suffix(' g')
            ->numeric(1, ',', ' ')
            ->placeholder('—')
            ->sortable()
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
