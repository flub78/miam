<?php

namespace App\Filament\App\Resources\Meals\Schemas;

use App\Assistant\EstimationRepas;
use App\Models\Meal;
use App\Models\MealItem;
use App\Models\ReferenceFood;
use App\Services\DailyBalance;
use App\Services\Nombre;
use Carbon\CarbonImmutable;
use Filament\Actions\Action;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Actions;
use Filament\Schemas\Components\Callout;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Laraskel\Llm\EchecLlm;
use Livewire\Component;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use WeakMap;

/**
 * Formulaire d'un repas : moment et contexte (FR-18), aliments saisis à la
 * main, total, budget restant du jour avant enregistrement (FR-17), photo
 * privée (FR-19). Une date antérieure est admise (FR-20).
 */
class MealForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->columns(1)
            ->components([
                Section::make('Description et photo')
                    ->description('Décrivez le repas ou photographiez l\'assiette, puis demandez une estimation à l\'assistant ; vous pouvez aussi détailler les aliments vous-même.')
                    ->columns(['default' => 1, 'md' => 2])
                    ->schema([
                        Textarea::make('description')
                            ->label('Description')
                            ->placeholder('Ex. : une assiette de spaghetti bolognaise, une salade verte, un yaourt nature')
                            ->rows(3)
                            ->maxLength(1000),
                        FileUpload::make('photo_path')
                            ->label('Photo')
                            ->image()
                            ->disk(Meal::DISQUE_PHOTOS)
                            ->directory(fn (): string => Meal::dossierPhotos((int) Auth::id()))
                            ->visibility('private')
                            ->maxSize(10240)
                            ->helperText('Visible de vous seul ; vous pouvez la retirer sans supprimer le repas.'),
                        Actions::make([
                            Action::make('estimer')
                                ->label('Estimer avec l\'assistant')
                                ->icon(Heroicon::OutlinedSparkles)
                                ->action(fn (Get $get, Set $set) => self::estimer($get, $set)),
                        ])->key('assistant')->columnSpanFull(),
                    ]),
                Section::make('Repas')
                    ->columns(['default' => 1, 'md' => 2])
                    ->schema([
                        DateTimePicker::make('eaten_at')
                            ->label('Date et heure')
                            ->seconds(false)
                            ->default(now())
                            ->maxDate(now()->endOfDay())
                            ->required()
                            ->live()
                            ->validationMessages([
                                'before_or_equal' => 'Un repas ne peut pas être daté dans le futur.',
                            ]),
                        TextInput::make('moment')
                            ->label('Moment')
                            ->datalist(Meal::MOMENTS)
                            ->default(fn (): string => self::momentProbable(CarbonImmutable::now()))
                            ->helperText('Choisissez dans la liste ou saisissez un autre moment.')
                            ->required()
                            ->maxLength(40),
                        TextInput::make('context_tag')
                            ->label('Contexte')
                            ->datalist(fn (): array => Meal::contextesConnus())
                            ->placeholder('Ex. : repas amis, aéroclub')
                            ->helperText('Facultatif : regroupe les repas d\'un même contexte social.')
                            ->maxLength(60),
                    ]),
                Section::make('Aliments')
                    ->description('Facultatif. Une quantité en g, ml, pièce ou portion enrichit votre table de référence ; un aliment connu de la table est calculé à partir de la quantité.')
                    ->schema([
                        Repeater::make('items')
                            ->hiddenLabel()
                            ->relationship()
                            ->defaultItems(0)
                            ->addActionLabel('Ajouter un aliment')
                            ->columns(['default' => 2, 'md' => 4])
                            ->live()
                            ->afterStateUpdated(fn (Get $get, Set $set) => self::reporterLeTotal($get, $set))
                            ->schema([
                                TextInput::make('label')
                                    ->label('Aliment')
                                    ->datalist(fn (): array => self::libellesConnus()->all())
                                    ->required()
                                    ->maxLength(150)
                                    ->columnSpan(['default' => 2, 'md' => 1])
                                    ->live(onBlur: true)
                                    ->afterStateUpdated(fn (Get $get, Set $set) => self::proposerLesCalories($get, $set)),
                                TextInput::make('quantity')
                                    ->label('Quantité')
                                    ->numeric()
                                    ->minValue(0.1)
                                    ->maxValue(10000)
                                    ->step(0.1)
                                    ->live(onBlur: true)
                                    ->afterStateUpdated(fn (Get $get, Set $set) => self::proposerLesCalories($get, $set)),
                                Select::make('unit')
                                    ->label('Unité')
                                    ->options(MealItem::UNITES)
                                    ->default('g')
                                    ->requiredWith('quantity')
                                    ->live()
                                    ->afterStateUpdated(fn (Get $get, Set $set) => self::proposerLesCalories($get, $set)),
                                TextInput::make('kcal')
                                    ->label('Calories')
                                    ->suffix('kcal')
                                    ->numeric()
                                    ->integer()
                                    ->minValue(0)
                                    ->maxValue(10000)
                                    ->required()
                                    ->live(onBlur: true)
                                    ->afterStateUpdated(fn (Get $get, Set $set) => self::reporterLeTotal($get, $set, '../../')),
                            ]),
                    ]),
                Section::make('Total')
                    ->schema([
                        TextInput::make('estimated_kcal')
                            ->label('Calories du repas')
                            ->suffix('kcal')
                            ->numeric()
                            ->integer()
                            ->minValue(0)
                            ->maxValue(10000)
                            ->required()
                            ->live(onBlur: true)
                            ->readOnly(fn (Get $get): bool => filled($get('items')))
                            ->helperText(fn (Get $get): string => filled($get('items'))
                                ? 'Somme des aliments détaillés : corrigez les calories des aliments pour la modifier.'
                                : 'Votre estimation globale ; détaillez les aliments pour la calculer.')
                            ->validationMessages([
                                'required' => 'Indiquez les calories du repas (ou détaillez les aliments) : elles alimentent le budget du jour.',
                            ]),
                        Callout::make(fn (Get $get, ?Meal $record, Component $livewire): string => self::titreBudget(self::budget($get, $record, $livewire)))
                            ->description(fn (Get $get, ?Meal $record, Component $livewire): ?string => self::detailBudget(self::budget($get, $record, $livewire)))
                            ->color(fn (Get $get, ?Meal $record, Component $livewire): string => self::couleurBudget(self::budget($get, $record, $livewire))),
                    ]),
                Section::make('Note')
                    ->collapsible()
                    ->schema([
                        Textarea::make('note')
                            ->label('Note')
                            ->rows(2)
                            ->maxLength(1000),
                    ]),
            ]);
    }

    /**
     * Demande à l'assistant d'estimer le repas à partir de la description et de
     * la photo, puis remplit les aliments et le total, que l'utilisateur peut
     * corriger avant d'enregistrer. Assistant indisponible : message explicite,
     * le formulaire reste utilisable à la main (mode dégradé).
     */
    private static function estimer(Get $get, Set $set): void
    {
        try {
            $estimation = app(EstimationRepas::class)->estimer(
                Auth::user() ?? throw new EchecLlm('Session expirée : reconnectez-vous pour utiliser l\'assistant.'),
                $get('description'),
                self::cheminPhoto($get('photo_path')),
            );
        } catch (EchecLlm $echec) {
            Notification::make()
                ->danger()
                ->title('Estimation impossible')
                ->body($echec->getMessage()."\nVous pouvez saisir les aliments ou le total vous-même et enregistrer le repas.")
                ->persistent()
                ->send();

            return;
        }

        $set('items', collect($estimation->lignes)->mapWithKeys(fn (array $ligne): array => [(string) Str::uuid() => $ligne])->all());
        $set('estimated_kcal', $estimation->kcalTotal);

        Notification::make()
            ->success()
            ->title(sprintf('Estimation : %s kcal', Nombre::entier($estimation->kcalTotal)))
            ->body(implode("\n", array_filter([
                $estimation->remarque,
                'Vérifiez les aliments et les quantités ci-dessous, retirez ou corrigez ce qui ne convient pas, puis enregistrez.',
                $estimation->mention,
            ])))
            ->persistent()
            ->send();
    }

    /**
     * Chemin local de la photo du formulaire : fichier tout juste téléversé, ou
     * photo déjà enregistrée du repas ; `null` sans photo.
     */
    private static function cheminPhoto(mixed $etat): ?string
    {
        foreach (is_array($etat) ? $etat : [$etat] as $fichier) {
            if ($fichier instanceof TemporaryUploadedFile) {
                return $fichier->getRealPath() ?: null;
            }

            if (is_string($fichier) && $fichier !== '') {
                return Storage::disk(Meal::DISQUE_PHOTOS)->path($fichier);
            }
        }

        return null;
    }

    /**
     * Moment proposé par défaut selon l'heure.
     */
    public static function momentProbable(CarbonImmutable $instant): string
    {
        return match (true) {
            $instant->hour < 11 => 'Petit-déjeuner',
            $instant->hour < 15 => 'Déjeuner',
            $instant->hour < 18 => 'Goûter',
            default => 'Dîner',
        };
    }

    /**
     * Calories d'une ligne déduites de la table de référence, `null` si
     * l'aliment est inconnu ou que la quantité ne permet pas le calcul.
     */
    public static function caloriesDeReference(string $libelle, float $quantite, string $unite): ?int
    {
        $entree = ReferenceFood::query()->where('normalized_label', ReferenceFood::normaliser($libelle))->first();

        if ($entree === null || $quantite <= 0) {
            return null;
        }

        if (in_array($unite, MealItem::UNITES_POUR_100, true)) {
            return $entree->kcal_per_100 === null ? null : (int) round((float) $entree->kcal_per_100 * $quantite / 100);
        }

        return $entree->kcal_per_unit === null ? null : (int) round((float) $entree->kcal_per_unit * $quantite);
    }

    private static function proposerLesCalories(Get $get, Set $set): void
    {
        $libelle = (string) $get('label');
        $quantite = (float) $get('quantity');

        if ($libelle !== '' && $quantite > 0 && blank($get('kcal'))) {
            $kcal = self::caloriesDeReference($libelle, $quantite, (string) $get('unit'));

            if ($kcal !== null) {
                $set('kcal', $kcal);
            }
        }

        self::reporterLeTotal($get, $set, '../../');
    }

    /**
     * Total des lignes reporté sur le repas, quand des lignes existent.
     */
    private static function reporterLeTotal(Get $get, Set $set, string $racine = ''): void
    {
        $lignes = $get($racine.'items') ?? [];

        if (! is_array($lignes) || $lignes === []) {
            return;
        }

        $set($racine.'estimated_kcal', (int) array_sum(array_map(fn (array $ligne): int => (int) ($ligne['kcal'] ?? 0), $lignes)));
    }

    /**
     * Restant du jour par composant Livewire et par jour : le titre, le détail
     * et la couleur de l'encart partagent un seul calcul par rendu (chaque
     * requête Livewire réhydrate un nouveau composant, donc un cache vide).
     *
     * @var WeakMap<Component, array<string, ?int>>|null
     */
    private static ?WeakMap $restantsDuRendu = null;

    /**
     * Restant du jour hors ce repas, et après lui ; `null` sans objectif.
     *
     * @return array{avant: int, apres: int}|null
     */
    private static function budget(Get $get, ?Meal $record, Component $livewire): ?array
    {
        $jour = CarbonImmutable::parse($get('eaten_at') ?? now());
        self::$restantsDuRendu ??= new WeakMap;
        $restants = self::$restantsDuRendu[$livewire] ?? [];

        if (! array_key_exists($jour->toDateString(), $restants)) {
            $restants[$jour->toDateString()] = DailyBalance::duJour($jour)->restantDuJour($jour);
            self::$restantsDuRendu[$livewire] = $restants;
        }

        $restant = $restants[$jour->toDateString()];

        if ($restant === null) {
            return null;
        }

        if ($record !== null && $record->eaten_at->isSameDay($jour)) {
            $restant += (int) $record->getOriginal('estimated_kcal');
        }

        return ['avant' => $restant, 'apres' => $restant - (int) $get('estimated_kcal')];
    }

    /**
     * @param  array{avant: int, apres: int}|null  $budget
     */
    private static function titreBudget(?array $budget): string
    {
        return match (true) {
            $budget === null => 'Budget du jour : fixez d\'abord un objectif dans « Objectifs »',
            $budget['avant'] < 0 => sprintf('Budget de ce jour-là déjà dépassé de %s kcal', Nombre::entier(-$budget['avant'])),
            default => sprintf('Budget restant ce jour-là : %s kcal', Nombre::entier($budget['avant'])),
        };
    }

    /**
     * @param  array{avant: int, apres: int}|null  $budget
     */
    private static function detailBudget(?array $budget): ?string
    {
        if ($budget === null) {
            return null;
        }

        return $budget['apres'] >= 0
            ? sprintf('Après ce repas : il restera %s kcal.', Nombre::entier($budget['apres']))
            : sprintf('Après ce repas : dépassement de %s kcal.', Nombre::entier(-$budget['apres']));
    }

    /**
     * @param  array{avant: int, apres: int}|null  $budget
     */
    private static function couleurBudget(?array $budget): string
    {
        return match (true) {
            $budget === null => 'gray',
            $budget['apres'] < 0 => 'danger',
            default => 'success',
        };
    }

    /**
     * @return Collection<int, string>
     */
    private static function libellesConnus(): Collection
    {
        return once(fn (): Collection => ReferenceFood::query()->orderBy('label')->pluck('label'));
    }
}
