<?php

namespace App\Filament\App\Resources\Meals\Schemas;

use App\Assistant\EstimationRepas;
use App\Filament\App\Forms\BoutonPhoto;
use App\Filament\App\Forms\ChoixCiqual;
use App\Models\Meal;
use App\Models\MealItem;
use App\Models\ReferenceFood;
use App\Services\Ciqual;
use App\Services\DailyBalance;
use App\Services\Nombre;
use App\Services\PhotoPrivee;
use App\Services\ProteinEstimator;
use Carbon\CarbonImmutable;
use Filament\Actions\Action;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Hidden;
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
                            ->aboveContent(BoutonPhoto::make())
                            ->image()
                            ->disk(Meal::DISQUE_PHOTOS)
                            ->directory(fn (): string => Meal::dossierPhotos((int) Auth::id()))
                            ->visibility('private')
                            ->maxSize(10240)
                            ->preventFilePathTampering(allowFilePathUsing: fn (string $file): bool => PhotoPrivee::estDans($file, Meal::dossierPhotos((int) Auth::id())))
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
                    ->description('Facultatif. Une quantité en g, ml, cuillère (cc, cs), pièce ou portion enrichit votre table de référence ; un aliment connu de la table est calculé à partir de la quantité. À défaut, ses protéines viennent de l\'aliment le plus proche, indiqué sous le champ.')
                    ->schema([
                        Repeater::make('items')
                            ->hiddenLabel()
                            ->relationship()
                            ->defaultItems(0)
                            ->addActionLabel('Ajouter un aliment')
                            ->columns(['default' => 2, 'md' => 5])
                            ->live()
                            ->afterStateUpdated(fn (Get $get, Set $set) => self::reporterLeTotal($get, $set))
                            ->schema([
                                // valeurs de l'estimation ou des tables, pour recalculer si la quantité est corrigée ;
                                // la source n'est connue que d'un champ rempli d'après les tables
                                Hidden::make('kcal_reference')->dehydrated(false),
                                Hidden::make('protein_reference')->dehydrated(false),
                                Hidden::make('kcal_source')->dehydrated(false),
                                Hidden::make('protein_source')->dehydrated(false),
                                TextInput::make('label')
                                    ->label('Aliment')
                                    ->datalist(fn (): array => self::libellesConnus()->all())
                                    ->required()
                                    ->maxLength(150)
                                    ->columnSpan(['default' => 2, 'md' => 1])
                                    ->live(onBlur: true)
                                    ->afterStateUpdated(fn (Get $get, Set $set) => self::oublierLaReference($get, $set)),
                                TextInput::make('quantity')
                                    ->label('Quantité')
                                    ->numeric()
                                    ->minValue(0.1)
                                    ->maxValue(10000)
                                    ->step(0.1)
                                    ->live(onBlur: true)
                                    ->afterStateUpdated(fn (Get $get, Set $set) => self::proposerLesValeurs($get, $set)),
                                Select::make('unit')
                                    ->label('Unité')
                                    ->options(MealItem::UNITES)
                                    ->default('g')
                                    ->requiredWith('quantity')
                                    ->live()
                                    ->afterStateUpdated(fn (Get $get, Set $set) => self::oublierLaReference($get, $set)),
                                TextInput::make('kcal')
                                    ->label('Calories')
                                    ->suffix('kcal')
                                    ->numeric()
                                    ->integer()
                                    ->minValue(0)
                                    ->maxValue(10000)
                                    ->required()
                                    ->live(onBlur: true)
                                    ->afterStateUpdated(function (Get $get, Set $set): void {
                                        // les calories saisies à la main priment sur l'estimation
                                        $set('kcal_reference', null);
                                        $set('kcal_source', null);
                                        self::reporterLeTotal($get, $set, '../../');
                                    }),
                                TextInput::make('protein_g')
                                    ->label('Protéines')
                                    ->suffix('g')
                                    ->numeric()
                                    ->minValue(0)
                                    ->maxValue(1000)
                                    ->step(0.1)
                                    ->helperText(fn (Get $get): ?string => filled($get('protein_source')) ? 'D\'après '.$get('protein_source') : null)
                                    ->live(onBlur: true)
                                    ->afterStateUpdated(function (Get $get, Set $set): void {
                                        $set('protein_reference', null);
                                        $set('protein_source', null);
                                        self::reporterLeTotal($get, $set, '../../');
                                    }),
                            ]),
                        Actions::make([
                            Action::make('ciqual')
                                ->label('Ajouter depuis la table officielle')
                                ->icon(Heroicon::OutlinedMagnifyingGlass)
                                ->modalHeading('Ajouter un aliment de la table officielle')
                                ->modalSubmitActionLabel('Ajouter au repas')
                                ->schema([
                                    ChoixCiqual::make()->required(),
                                    TextInput::make('quantity')
                                        ->label('Quantité')
                                        ->suffix('g')
                                        ->numeric()
                                        ->minValue(0.1)
                                        ->maxValue(10000)
                                        ->step(0.1)
                                        ->required(),
                                ])
                                ->action(fn (array $data, Get $schemaGet, Set $schemaSet) => self::ajouterDepuisCiqual($data, $schemaGet, $schemaSet)),
                        ])->key('table-officielle'),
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
                        // dernier total de protéines calculé, à ne pas confondre avec un total saisi
                        Hidden::make('proteines_calculees')
                            ->dehydrated(false)
                            ->afterStateHydrated(fn (Hidden $component, ?Meal $record) => $component->state(
                                $record !== null && $record->items->isNotEmpty() && ! $record->items->contains('protein_g', null) ? $record->protein_g : null,
                            )),
                        TextInput::make('protein_g')
                            ->label('Protéines du repas')
                            ->suffix('g')
                            ->numeric()
                            ->minValue(0)
                            ->maxValue(1000)
                            ->step(0.1)
                            ->readOnly(fn (Get $get): bool => filled($get('items')) && self::alimentsSansProteines($get('items')) === [])
                            ->helperText(fn (Get $get): string => match (true) {
                                blank($get('items')) => 'Facultatif.',
                                self::alimentsSansProteines($get('items')) === [] => 'Somme des aliments détaillés : corrigez leurs protéines pour la modifier.',
                                default => 'Protéines inconnues pour : '.implode(', ', self::alimentsSansProteines($get('items'))).'. Complétez-les, ou saisissez le total.',
                            }),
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
        self::reporterLeTotal($get, $set);

        $aCompleter = $estimation->alimentsACompleter();

        Notification::make()
            ->status($aCompleter === [] ? 'success' : 'warning')
            ->title(sprintf($aCompleter === [] ? 'Estimation : %s kcal' : 'Estimation incomplète : %s kcal', Nombre::entier($estimation->kcalTotal)))
            ->body(implode("\n", array_filter([
                $aCompleter === [] ? null : 'Calories à saisir (non comptées dans le total) : '.implode(', ', $aCompleter).'.',
                $estimation->officiels === [] ? null : sprintf(
                    'Valeurs officielles (%s) : %s.',
                    Ciqual::MENTION,
                    implode(' ; ', array_map(fn (array $officiel): string => sprintf('%s = « %s »%s', $officiel['libelle'], $officiel['nom'], $officiel['proteines_seules'] ? ' (protéines seulement)' : ''), $estimation->officiels)),
                ),
                $estimation->remarque,
                'Vérifiez les aliments et les quantités ci-dessous, retirez ou corrigez ce qui ne convient pas, puis enregistrez.',
                $estimation->mention,
            ])))
            ->persistent()
            ->send();
    }

    /**
     * Ajoute au repas un aliment de la table officielle (FR-71). S'il est déjà
     * dans la table de l'utilisateur, les valeurs de celui-ci priment.
     *
     * @param  array<string, mixed>  $data
     */
    private static function ajouterDepuisCiqual(array $data, Get $get, Set $set): void
    {
        $aliment = Ciqual::parCode((string) $data['ciqual']);

        if ($aliment === null) {
            Notification::make()->danger()->title('Aliment introuvable')->body('Cet aliment n\'est pas dans la table officielle : refaites la recherche.')->send();

            return;
        }

        $libelle = Ciqual::nomEnregistrable($aliment);
        $quantite = round((float) $data['quantity'], 1);
        $kcal = ReferenceFood::valeurPour($libelle, 'g') ?? $aliment['kcal'];
        $proteines = ReferenceFood::proteinesPour($libelle, 'g') ?? $aliment['proteines'];

        $set('items', [...($get('items') ?? []), (string) Str::uuid() => [
            'label' => $libelle,
            'quantity' => $quantite,
            'unit' => 'g',
            'kcal' => MealItem::calories($kcal, $quantite, 'g'),
            'kcal_reference' => $kcal,
            'protein_g' => MealItem::proteines($proteines, $quantite, 'g'),
            'protein_reference' => $proteines,
        ]]);
        self::reporterLeTotal($get, $set);
    }

    /**
     * Chemin absolu de la photo du formulaire : un envoi de la requête, ou une
     * photo déjà stockée dans le dossier de l'utilisateur ; `null` sans photo.
     *
     * @throws EchecLlm chemin hors du dossier de l'utilisateur (état substitué)
     */
    private static function cheminPhoto(mixed $etat): ?string
    {
        foreach (is_array($etat) ? $etat : [$etat] as $fichier) {
            if ($fichier instanceof TemporaryUploadedFile) {
                return $fichier->getRealPath() ?: null;
            }

            if (is_string($fichier) && $fichier !== '') {
                if (! PhotoPrivee::estDans($fichier, Meal::dossierPhotos((int) Auth::id()))) {
                    throw new EchecLlm('Photo non reconnue : retirez-la et joignez-la à nouveau.');
                }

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
     * Calories et protéines de la quantité saisie. Une valeur de référence connue
     * (table ou estimation) est recalculée ; à défaut, un champ vide est rempli
     * d'après les tables. Les calories exigent le nom exact, car elles comptent
     * dans le budget ; les protéines admettent un nom approchant, affiché.
     */
    private static function proposerLesValeurs(Get $get, Set $set): void
    {
        $libelle = trim((string) $get('label'));
        $quantite = (float) $get('quantity');
        $unite = (string) $get('unit');

        if ($quantite > 0) {
            if ($libelle !== '' && blank($get('kcal')) && ! is_numeric($get('kcal_reference'))) {
                $kcal = ReferenceFood::valeurPour($libelle, $unite);
                $set('kcal_reference', $kcal);
                $set('kcal_source', $kcal === null ? null : $libelle);
            }

            if ($libelle !== '' && blank($get('protein_g')) && ! is_numeric($get('protein_reference'))) {
                $proposition = (new ProteinEstimator(ReferenceFood::query()->get()))->proposer($libelle, $unite);
                $set('protein_reference', $proposition['valeur'] ?? null);
                $set('protein_source', $proposition === null ? null : sprintf('« %s » (%s)', $proposition['nom'], $proposition['officiel'] ? 'table officielle' : 'votre table'));
            }

            if (is_numeric($get('kcal_reference'))) {
                $set('kcal', MealItem::calories((float) $get('kcal_reference'), $quantite, $unite));
            }

            if (is_numeric($get('protein_reference'))) {
                $set('protein_g', MealItem::proteines((float) $get('protein_reference'), $quantite, $unite));
            }
        }

        self::reporterLeTotal($get, $set, '../../');
    }

    /**
     * Aliment renommé ou unité changée : la valeur de référence ne vaut plus. Un
     * champ rempli d'après les tables est vidé pour l'être à nouveau ; une valeur
     * saisie, ou estimée par l'assistant, est gardée.
     */
    private static function oublierLaReference(Get $get, Set $set): void
    {
        foreach (['kcal' => 'kcal', 'protein' => 'protein_g'] as $prefixe => $champ) {
            if (filled($get($prefixe.'_source'))) {
                $set($champ, null);
            }

            $set($prefixe.'_reference', null);
            $set($prefixe.'_source', null);
        }

        self::proposerLesValeurs($get, $set);
    }

    /**
     * Total des lignes reporté sur le repas, quand des lignes existent. Les
     * protéines ne sont totalisées que si toutes les lignes ont les leurs ; sinon,
     * un total calculé auparavant est retiré, un total saisi est gardé.
     */
    private static function reporterLeTotal(Get $get, Set $set, string $racine = ''): void
    {
        $lignes = $get($racine.'items') ?? [];

        if (! is_array($lignes) || $lignes === []) {
            return;
        }

        $set($racine.'estimated_kcal', (int) array_sum(array_map(fn (array $ligne): int => (int) ($ligne['kcal'] ?? 0), $lignes)));

        $total = self::alimentsSansProteines($lignes) === []
            ? round(array_sum(array_map(fn (array $ligne): float => (float) $ligne['protein_g'], $lignes)), 1)
            : null;
        $calcule = $get($racine.'proteines_calculees');

        if ($total !== null || (is_numeric($calcule) && (float) $calcule === (float) $get($racine.'protein_g'))) {
            $set($racine.'protein_g', $total);
        }

        $set($racine.'proteines_calculees', $total);
    }

    /**
     * @param  array<array<string, mixed>>  $lignes  état des lignes du formulaire
     * @return list<string> noms des aliments dont les protéines sont inconnues
     */
    private static function alimentsSansProteines(array $lignes): array
    {
        return array_values(array_map(
            fn (array $ligne): string => filled($ligne['label'] ?? null) ? (string) $ligne['label'] : 'aliment sans nom',
            array_filter($lignes, fn (array $ligne): bool => ! is_numeric($ligne['protein_g'] ?? null)),
        ));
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
