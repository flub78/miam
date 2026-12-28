<?php

namespace App\Filament\App\Resources\BodyMeasurements;

use App\Enums\TypeMesure;
use App\Filament\App\Pages\TableauDeBord;
use App\Filament\App\Resources\BodyMeasurements\Pages\ManageBodyMeasurements;
use App\Models\BodyMeasurement;
use BackedEnum;
use Filament\Actions\CreateAction;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Laraskel\Charts\Widgets\Graphique;
use UnitEnum;

/**
 * Mensurations de l'utilisateur connecté (FR-65, FR-66) : tour de taille et masse
 * grasse, avec la courbe du tour de taille au-dessus de la liste (FR-32).
 */
class BodyMeasurementResource extends Resource
{
    protected static ?string $model = BodyMeasurement::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedArrowsRightLeft;

    protected static string|UnitEnum|null $navigationGroup = 'Suivi';

    protected static ?string $navigationLabel = 'Mensurations';

    protected static ?string $modelLabel = 'mensuration';

    protected static ?string $pluralModelLabel = 'Mensurations';

    protected static ?string $slug = 'mensurations';

    protected static bool $hasTitleCaseModelLabel = false;

    protected static ?int $navigationSort = 2;

    public static function form(Schema $schema): Schema
    {
        return $schema
            ->columns(2)
            ->components([
                Select::make('kind')
                    ->label('Mesure')
                    ->options(TypeMesure::options())
                    ->default(TypeMesure::TourDeTaille->value)
                    ->selectablePlaceholder(false)
                    ->live()
                    ->required()
                    ->helperText(fn (Get $get): string => match (self::type($get)) {
                        TypeMesure::TourDeTaille => 'Debout, à la fin d\'une expiration normale, à mi-distance entre le bas des côtes et le haut de la hanche. Une mesure toutes les 2 à 3 semaines suffit.',
                        TypeMesure::MasseGrasse => 'Si votre balance la donne avec le poids, vous pouvez plutôt la saisir dans la pesée.',
                    })
                    ->columnSpanFull(),
                DatePicker::make('measured_on')
                    ->label('Date')
                    ->default(now())
                    ->maxDate(now())
                    ->required()
                    ->validationMessages([
                        'before_or_equal' => 'Une mesure ne peut pas être datée dans le futur.',
                    ]),
                TextInput::make('value')
                    ->label(fn (Get $get): string => self::type($get)->libelle())
                    ->suffix(fn (Get $get): string => self::type($get)->unite())
                    ->numeric()
                    ->minValue(fn (Get $get): int => self::type($get)->minimum())
                    ->maxValue(fn (Get $get): int => self::type($get)->maximum())
                    ->step(0.1)
                    ->required()
                    ->validationMessages([
                        'required' => fn (Get $get): string => self::attendu(self::type($get)),
                        'min' => fn (Get $get): string => self::attendu(self::type($get)),
                        'max' => fn (Get $get): string => self::attendu(self::type($get)),
                    ]),
                Textarea::make('note')
                    ->label('Note')
                    ->rows(2)
                    ->maxLength(500)
                    ->columnSpanFull(),
            ]);
    }

    /**
     * Saisie d'une mensuration en fenêtre modale, depuis la liste ou le tableau de bord, où
     * elle ramène (FR-77).
     */
    public static function actionCreer(): CreateAction
    {
        return CreateAction::make()
            ->model(BodyMeasurement::class)
            ->authorize(fn (): bool => self::canCreate())
            ->schema(fn (Schema $schema): Schema => self::form($schema))
            ->label('Nouvelle mesure')
            ->modalHeading('Nouvelle mesure')
            ->createAnother(false)
            ->successRedirectUrl(fn (): string => TableauDeBord::getUrl());
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('measured_on', 'desc')
            ->emptyStateHeading('Aucune mensuration')
            ->emptyStateDescription('Ajoutez votre tour de taille : la courbe le compare à votre taille.')
            ->columns([
                TextColumn::make('measured_on')->label('Date')->date('d/m/Y')->sortable(),
                TextColumn::make('kind')->label('Mesure')->formatStateUsing(fn (TypeMesure $state): string => $state->libelle()),
                TextColumn::make('value')->label('Valeur')->numeric(1, ',', ' ')->suffix(fn (BodyMeasurement $record): string => ' '.$record->kind->unite()),
                TextColumn::make('note')->label('Note')->limit(60)->wrap()->toggleable()->visibleFrom('md'),
            ])
            ->filters([
                SelectFilter::make('kind')->label('Mesure')->options(TypeMesure::options()),
            ])
            ->recordActions([
                EditAction::make()->button()->labeledFrom('md')->after(fn (ManageBodyMeasurements $livewire) => $livewire->dispatch(Graphique::EVENEMENT_RAFRAICHIR)),
                DeleteAction::make()->button()->labeledFrom('md')->after(fn (ManageBodyMeasurements $livewire) => $livewire->dispatch(Graphique::EVENEMENT_RAFRAICHIR)),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ManageBodyMeasurements::route('/'),
        ];
    }

    /**
     * Type choisi dans le formulaire (valeur brute à la saisie, enum à la correction).
     */
    private static function type(Get $get): TypeMesure
    {
        $etat = $get('kind');

        return $etat instanceof TypeMesure ? $etat : (TypeMesure::tryFrom((string) $etat) ?? TypeMesure::TourDeTaille);
    }

    private static function attendu(TypeMesure $type): string
    {
        return sprintf('Indiquez %s entre %d et %d %s.', $type === TypeMesure::TourDeTaille ? 'un tour de taille' : 'une masse grasse', $type->minimum(), $type->maximum(), $type->unite());
    }
}
