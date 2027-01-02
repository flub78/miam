<?php

namespace App\Filament\App\Resources\Meals\Schemas;

use App\Assistant\CorrectionRepas;
use App\Assistant\Estimation;
use App\Assistant\EstimationRepas;
use App\Enums\Nutriment;
use App\Filament\App\Actions\ScanAliment;
use App\Filament\App\Forms\BoutonPhoto;
use App\Filament\App\Forms\ChoixCiqual;
use App\Filament\App\Resources\Meals\Pages\CreateMeal;
use App\Filament\App\Resources\Meals\Pages\EditMeal;
use App\Models\Meal;
use App\Models\MealItem;
use App\Models\ReferenceFood;
use App\Services\Ciqual;
use App\Services\DailyBalance;
use App\Services\Nombre;
use App\Services\NutrientEstimator;
use App\Services\NutrimentsDuRepas;
use App\Services\PhotoPrivee;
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
use Filament\Schemas\Components\Text;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Components\View;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Support\Livewire\Partials\PartialsComponentHook;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Laraskel\Llm\EchecLlm;
use Livewire\Component;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use LogicException;
use WeakMap;

/**
 * Formulaire d'un repas : moment et contexte (FR-18), aliments saisis à la
 * main, total, budget restant du jour avant enregistrement (FR-17), photos
 * privées (FR-19). Une date antérieure est admise (FR-20).
 *
 * Les estimations se cumulent : chaque photo n'est analysée qu'une fois et ses
 * aliments s'ajoutent aux autres. Chaque aliment garde sa photo d'origine
 * (`photo_path` : clé du fichier dans l'état du champ tant qu'il n'est pas
 * enregistré, chemin ensuite) ; retirer la photo retire ses aliments.
 */
class MealForm
{
    /**
     * Valeurs d'une ligne qui suivent sa quantité et son unité : préfixe de leurs
     * champs de travail => champ.
     *
     * @var array<'kcal'|value-of<Nutriment>, string>
     */
    private const VALEURS = ['kcal' => 'kcal', 'protein' => 'protein_g', 'carb' => 'carb_g', 'fat' => 'fat_g', 'fiber' => 'fiber_g'];

    /**
     * Celles que l'utilisateur saisit, et qu'un champ vidé remet à leur valeur par défaut.
     */
    private const SAISIES = ['kcal', 'protein'];

    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->columns(1)
            ->components([
                Section::make('Description et photos')
                    ->description('Décrivez le repas ou photographiez chaque plat (entrée, plat, dessert…), puis demandez une estimation à l\'assistant : les aliments de chaque nouvelle photo s\'ajoutent aux précédents. Vous pouvez aussi détailler les aliments vous-même.')
                    ->columns(['default' => 1, 'md' => 2])
                    ->schema([
                        Textarea::make('description')
                            ->label('Description')
                            ->placeholder('Ex. : une assiette de spaghetti bolognaise, une salade verte, un yaourt nature')
                            ->rows(3)
                            ->maxLength(1000),
                        FileUpload::make('photo_paths')
                            ->label('Photos')
                            ->aboveContent(BoutonPhoto::make())
                            ->image()
                            ->multiple()
                            ->appendFiles()
                            ->maxFiles(Meal::PHOTOS_MAX)
                            ->disk(Meal::DISQUE_PHOTOS)
                            ->directory(fn (): string => Meal::dossierPhotos((int) Auth::id()))
                            ->visibility('private')
                            ->maxSize(fn (?Meal $record): int => self::tailleMaxKo($record))
                            ->preventFilePathTampering(allowFilePathUsing: fn (string $file): bool => PhotoPrivee::estDans($file, Meal::dossierPhotos((int) Auth::id())))
                            ->afterStateUpdated(fn (Get $get, Set $set, Component $livewire) => self::retirerLesAlimentsSansPhoto($get, $set, $livewire))
                            ->helperText(sprintf('%d au plus, visibles de vous seul. Supprimer une photo retire aussi les aliments que l\'assistant y a reconnus.', Meal::PHOTOS_MAX)),
                        // ce que l'assistant a déjà pris en compte, pour n'estimer ensuite que ce qui est nouveau
                        Hidden::make('estimated_photo_paths')
                            ->dehydrateStateUsing(fn (mixed $state, Component $livewire): array => array_values(array_filter(array_map(fn (mixed $photo): ?string => self::cheminEnregistre($photo, $livewire), Arr::wrap($state))))),
                        Hidden::make('description_estimee')
                            ->dehydrated(false)
                            ->afterStateHydrated(fn (Hidden $component, ?Meal $record) => $component->state($record?->items->isNotEmpty() ? $record->description : null)),
                        Actions::make([
                            Action::make('estimer')
                                ->label('Estimer avec l\'assistant')
                                ->icon(Heroicon::OutlinedSparkles)
                                ->action(fn (Get $get, Set $set, Component $livewire) => self::estimer($get, $set, $livewire)),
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
                            ->placeholder('Ex. : repas amis, restaurant')
                            ->helperText('Facultatif : regroupe les repas d\'un même contexte social.')
                            ->maxLength(60),
                    ]),
                Section::make('Aliments')
                    ->description('Facultatif. Une quantité en g, ml, cuillère (cc, cs), pièce ou portion enrichit votre table de référence ; un aliment connu de la table est calculé à partir de la quantité. À défaut, ses protéines viennent de l\'aliment le plus proche, indiqué sous le champ. Calories et protéines suivent la quantité, de même que les glucides, lipides et fibres, calculés sans rien saisir ; videz un champ corrigé pour retrouver sa valeur par défaut.')
                    ->schema([
                        Repeater::make('items')
                            ->hiddenLabel()
                            ->relationship()
                            ->mutateRelationshipDataBeforeFillUsing(fn (array $data, ?Meal $record): array => [...$data, 'photo_path' => self::photoConservee($data['photo_path'] ?? null, $record)])
                            ->mutateRelationshipDataBeforeCreateUsing(fn (array $data, Component $livewire): array => self::avecCheminDeLaPhoto($data, $livewire))
                            ->mutateRelationshipDataBeforeSaveUsing(fn (array $data, Component $livewire): array => self::avecCheminDeLaPhoto($data, $livewire))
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
                                // valeurs de référence d'origine (assistant, table officielle), reprises quand le champ est vidé
                                Hidden::make('kcal_defaut')->dehydrated(false),
                                Hidden::make('protein_defaut')->dehydrated(false),
                                // valeur gardée d'une ancienne unité, faute de pouvoir la convertir
                                Hidden::make('kcal_unite_changee')->dehydrated(false),
                                Hidden::make('protein_unite_changee')->dehydrated(false),
                                ...self::champsDeduits(),
                                Hidden::make('photo_path'),
                                TextInput::make('label')
                                    ->label('Aliment')
                                    ->datalist(fn (): array => self::libellesConnus()->all())
                                    ->required()
                                    ->maxLength(150)
                                    ->columnSpan(['default' => 2, 'md' => 1])
                                    ->helperText(fn (Get $get, Component $livewire): ?string => self::numeroDePhoto($get('photo_path'), $livewire))
                                    ->live(onBlur: true)
                                    ->afterStateUpdated(function (Get $get, Set $set): void {
                                        self::adapterLUnite($get, $set);
                                        self::oublierLaReference($get, $set);
                                    }),
                                TextInput::make('quantity')
                                    ->label('Quantité')
                                    ->numeric()
                                    ->minValue(0.1)
                                    ->maxValue(10000)
                                    ->step(0.1)
                                    ->live(onBlur: true)
                                    ->afterStateUpdated(fn (Get $get, Set $set, mixed $old) => self::suivreLaQuantite($get, $set, (float) $old)),
                                Select::make('unit')
                                    ->label('Unité')
                                    ->options(MealItem::UNITES)
                                    ->default('g')
                                    ->requiredWith('quantity')
                                    ->live()
                                    ->afterStateUpdated(fn (Get $get, Set $set, mixed $old) => self::suivreLUnite($get, $set, (string) $old)),
                                TextInput::make('kcal')
                                    ->label('Calories')
                                    ->suffix('kcal')
                                    ->numeric()
                                    ->integer()
                                    ->minValue(0)
                                    ->maxValue(10000)
                                    ->required()
                                    ->helperText(fn (Get $get): ?string => self::valeurAVerifier($get, 'kcal', 'kcal') ?? self::caloriesIncalculables($get))
                                    ->live(onBlur: true)
                                    ->afterStateUpdated(fn (Get $get, Set $set) => self::reprendreLaSaisie($get, $set, 'kcal', 'kcal')),
                                TextInput::make('protein_g')
                                    ->label('Protéines')
                                    ->suffix('g')
                                    ->numeric()
                                    ->minValue(0)
                                    ->maxValue(1000)
                                    ->step(0.1)
                                    ->helperText(fn (Get $get): ?string => self::valeurAVerifier($get, 'protein', 'protein_g') ?? (filled($get('protein_source')) ? 'D\'après '.$get('protein_source') : null))
                                    ->live(onBlur: true)
                                    ->afterStateUpdated(fn (Get $get, Set $set) => self::reprendreLaSaisie($get, $set, 'protein', 'protein_g')),
                                Text::make(fn (Get $get): ?string => self::nutrimentsDeLAliment($get))
                                    ->visible(fn (Get $get): bool => self::nutrimentsDeLAliment($get) !== null)
                                    ->columnSpanFull(),
                            ]),
                        Actions::make([
                            ScanAliment::scanner(fn (ReferenceFood $aliment, Get $schemaGet, Set $schemaSet) => self::ajouterDeLaTable($aliment, $schemaGet, $schemaSet)),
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
                        ])
                            ->key('table-officielle')
                            // ouverte par le scan d'un code inconnu ; sans bouton à elle
                            ->registerActions([
                                ScanAliment::nouveau(fn (ReferenceFood $aliment, Get $schemaGet, Set $schemaSet) => self::ajouterDeLaTable($aliment, $schemaGet, $schemaSet)),
                            ]),
                    ]),
                Section::make('Corriger avec l\'assistant')
                    ->description('Dites ce qui ne va pas : « ce n\'est pas du poulet mais de la dinde », « j\'ai laissé la moitié du riz », « il manque une cuillère d\'huile ». L\'assistant modifie les aliments ci-dessus ; rien n\'est définitif avant l\'enregistrement du repas. La discussion n\'est pas conservée.')
                    ->schema([
                        View::make('filament.app.forms.discussion-repas')
                            ->viewData(fn (Component $livewire): array => ['messages' => self::page($livewire)->messagesDuRepas])
                            ->visible(fn (Component $livewire): bool => self::page($livewire)->messagesDuRepas !== []),
                        Textarea::make('message_assistant')
                            ->label('Votre message')
                            ->rows(2)
                            ->dehydrated(false),
                        Actions::make([
                            Action::make('discuter')
                                ->label('Envoyer à l\'assistant')
                                ->icon(Heroicon::OutlinedPaperAirplane)
                                ->color('gray')
                                ->action(fn (Get $get, Set $set, Component $livewire) => self::discuter($get, $set, self::page($livewire))),
                        ])->key('discussion'),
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
                        Text::make(fn (Get $get): string => self::nutrimentsDuRepas($get('items') ?? []))
                            ->visible(fn (Get $get): bool => filled($get('items'))),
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
     * Demande à l'assistant d'estimer ce qui ne l'a pas encore été (nouvelles
     * photos, description modifiée) et ajoute les aliments reconnus à ceux du
     * repas, que l'utilisateur peut corriger avant d'enregistrer. Assistant
     * indisponible : message explicite, le formulaire reste utilisable à la main
     * (mode dégradé).
     */
    private static function estimer(Get $get, Set $set, Component $livewire): void
    {
        $lignes = $get('items') ?? [];
        $description = trim((string) $get('description'));
        $photos = self::photos($livewire);
        $estimees = $lignes === [] ? [] : Arr::wrap($get('estimated_photo_paths'));
        $nouvelles = array_filter($photos, fn (mixed $fichier, string $cle): bool => ! in_array($cle, $estimees, true) && ! in_array($fichier, $estimees, true), ARRAY_FILTER_USE_BOTH);

        if ($lignes !== [] && $nouvelles === [] && ($description === '' || $description === trim((string) $get('description_estimee')))) {
            Notification::make()
                ->info()
                ->title('Rien de nouveau à estimer')
                ->body('Ajoutez une photo ou complétez la description. Pour revoir les aliments déjà reconnus, corrigez-les ou écrivez à l\'assistant dans « Corriger avec l\'assistant ».')
                ->persistent()
                ->send();

            return;
        }

        try {
            $estimation = app(EstimationRepas::class)->estimer(
                Auth::user() ?? throw new EchecLlm('Session expirée : reconnectez-vous pour utiliser l\'assistant.'),
                $description,
                self::cheminsPhotos($photos, array_keys($nouvelles))['chemins'],
                array_values(array_filter(array_map(fn (array $ligne): string => trim((string) ($ligne['label'] ?? '')), $lignes))),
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

        $set('items', [...$lignes, ...self::lignesNouvelles($estimation->lignes, array_keys($photos))]);
        $set('estimated_photo_paths', [...$estimees, ...array_keys($nouvelles)]);
        $set('description_estimee', $description);
        self::reporterLeTotal($get, $set);
        self::annoncerLEstimation($estimation, $lignes !== [], (int) $get('estimated_kcal'));
    }

    private static function annoncerLEstimation(Estimation $estimation, bool $complement, int $total): void
    {
        if ($estimation->lignes === []) {
            Notification::make()
                ->warning()
                ->title('Aucun aliment à ajouter')
                ->body(implode("\n", array_filter([
                    'L\'assistant n\'a rien reconnu de plus que les aliments déjà présents. S\'il en manque, ajoutez-les ou dites-le-lui dans « Corriger avec l\'assistant ».',
                    $estimation->remarque,
                    $estimation->mention,
                ])))
                ->persistent()
                ->send();

            return;
        }

        $aCompleter = $estimation->alimentsACompleter();

        Notification::make()
            ->status($aCompleter === [] ? 'success' : 'warning')
            ->title(sprintf($aCompleter === [] ? 'Estimation : %s kcal' : 'Estimation incomplète : %s kcal', ($complement ? '+ ' : '').Nombre::entier($estimation->kcalTotal)))
            ->body(implode("\n", array_filter([
                $complement ? sprintf('Ajouté au repas : %s. Total du repas : %s kcal.', implode(', ', array_column($estimation->lignes, 'label')), Nombre::entier($total)) : null,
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
     * Transmet un message sur le repas à l'assistant et applique ses
     * modifications au formulaire (FR-74). En cas d'échec, le message reste
     * dans le champ pour être renvoyé.
     */
    private static function discuter(Get $get, Set $set, CreateMeal|EditMeal $page): void
    {
        $message = trim((string) $get('message_assistant'));
        $lignes = $get('items') ?? [];
        $photos = self::photos($page);

        try {
            ['chemins' => $chemins, 'ecartees' => $ecartees] = self::cheminsPhotos($photos, array_keys($photos), ecarterLesLourdes: true);
            $correction = app(CorrectionRepas::class)->corriger(
                Auth::user() ?? throw new EchecLlm('Session expirée : reconnectez-vous pour utiliser l\'assistant.'),
                $lignes,
                $get('description'),
                $chemins,
                array_map(fn (array $echange): array => ['role' => $echange['role'], 'texte' => implode("\n", [$echange['texte'], ...$echange['changements']])], $page->messagesDuRepas),
                $message,
            );
        } catch (EchecLlm $echec) {
            Notification::make()->danger()->title('L\'assistant n\'a pas pu répondre')->body($echec->getMessage())->persistent()->send();

            return;
        }

        if ($correction->lignes !== $lignes) {
            $set('items', self::avecCleDeLaPhoto($correction->lignes, array_keys($photos)));
            self::reporterOuViderLeTotal($get, $set);
        }

        $page->messagesDuRepas[] = ['role' => 'utilisateur', 'texte' => $message, 'changements' => [], 'mention' => null];
        $page->messagesDuRepas[] = ['role' => 'assistant', 'texte' => $correction->reponse, 'changements' => $correction->changements, 'mention' => $correction->mention];
        $set('message_assistant', null);

        if ($ecartees !== []) {
            Notification::make()->warning()->title('Photos non transmises à l\'assistant')->body(implode(', ', $ecartees).'. Trop lourdes : il a répondu sans les voir.')->persistent()->send();
        }

        if ($correction->aCompleter !== []) {
            Notification::make()->warning()->title('Calories à saisir')->body('Non comptées dans le total : '.implode(', ', $correction->aCompleter).'.')->persistent()->send();
        }
    }

    private static function page(Component $livewire): CreateMeal|EditMeal
    {
        return $livewire instanceof CreateMeal || $livewire instanceof EditMeal
            ? $livewire
            : throw new LogicException('Le formulaire de repas ne s\'emploie que dans les pages CreateMeal et EditMeal, pas dans '.$livewire::class.'.');
    }

    /**
     * Photos du formulaire sous leur clé, que `$get` ne donne pas.
     *
     * @return array<string, TemporaryUploadedFile|string>
     */
    private static function photos(Component $livewire): array
    {
        return array_filter(
            Arr::wrap(data_get($livewire, 'data.photo_paths')),
            fn (mixed $fichier): bool => $fichier instanceof TemporaryUploadedFile || (is_string($fichier) && $fichier !== ''),
        );
    }

    /**
     * @param  list<array<string, mixed>>  $lignes  {@see Estimation::$lignes}
     * @param  list<string>  $cles  clés des photos du repas, dans l'ordre
     * @return array<string, array<string, mixed>>
     */
    private static function lignesNouvelles(array $lignes, array $cles): array
    {
        return self::avecCleDeLaPhoto(collect($lignes)->mapWithKeys(fn (array $ligne): array => [(string) Str::uuid() => self::avecDefauts($ligne)])->all(), $cles);
    }

    /**
     * Remplace, dans les lignes venues de l'assistant, le rang de la photo par
     * la clé de celle-ci.
     *
     * @param  array<string, array<string, mixed>>  $lignes
     * @param  list<string>  $cles
     * @return array<string, array<string, mixed>>
     */
    private static function avecCleDeLaPhoto(array $lignes, array $cles): array
    {
        return array_map(function (array $ligne) use ($cles): array {
            if (array_key_exists('photo', $ligne)) {
                $ligne['photo_path'] = $ligne['photo'] === null ? null : $cles[$ligne['photo']];
                unset($ligne['photo']);
            }

            return $ligne;
        }, $lignes);
    }

    /**
     * Rang de la photo d'origine d'un aliment, `false` si elle n'est plus là.
     */
    private static function rangDeLaPhoto(mixed $origine, Component $livewire): int|false
    {
        $photos = self::photos($livewire);
        $rang = array_search($origine, array_keys($photos), true);

        return $rang === false ? array_search($origine, array_values($photos), true) : $rang;
    }

    private static function numeroDePhoto(mixed $origine, Component $livewire): ?string
    {
        $rang = blank($origine) ? false : self::rangDeLaPhoto($origine, $livewire);

        return $rang === false ? null : 'Photo '.($rang + 1);
    }

    /**
     * Photo supprimée du formulaire : les aliments qui en venaient partent avec
     * elle, et l'utilisateur est prévenu.
     */
    private static function retirerLesAlimentsSansPhoto(Get $get, Set $set, Component $livewire): void
    {
        $lignes = $get('items') ?? [];
        $retirees = array_filter($lignes, fn (array $ligne): bool => filled($ligne['photo_path'] ?? null) && self::rangDeLaPhoto($ligne['photo_path'], $livewire) === false);

        if ($retirees === []) {
            return;
        }

        $set('items', array_diff_key($lignes, $retirees));
        self::reporterOuViderLeTotal($get, $set);

        Notification::make()
            ->info()
            ->title('Photo et aliments retirés')
            ->body(sprintf('Reconnus sur cette photo : %s. Le repas enregistré ne change qu\'à l\'enregistrement du formulaire.', implode(', ', array_column($retirees, 'label'))))
            ->persistent()
            ->send();

        // Filament ne réaffiche pas la page après la suppression d'un fichier
        app(PartialsComponentHook::class)->forceRender($livewire);
    }

    /**
     * Photo d'origine d'un aliment enregistré, `null` si le fichier a disparu :
     * l'aliment ne doit pas être retiré pour autant.
     */
    private static function photoConservee(mixed $photo, ?Meal $repas): ?string
    {
        return is_string($photo) && in_array($photo, $repas->photo_paths ?? [], true) && Storage::disk(Meal::DISQUE_PHOTOS)->exists($photo) ? $photo : null;
    }

    /**
     * À l'enregistrement, les photos ont leur chemin définitif : il remplace la
     * clé dans la ligne. Une origine inconnue n'est pas enregistrée.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private static function avecCheminDeLaPhoto(array $data, Component $livewire): array
    {
        return [...$data, 'photo_path' => self::cheminEnregistre($data['photo_path'] ?? null, $livewire)];
    }

    /**
     * Chemin définitif d'une photo désignée par sa clé ou son chemin, `null` si
     * elle n'est pas dans le repas.
     */
    private static function cheminEnregistre(mixed $origine, Component $livewire): ?string
    {
        $rang = blank($origine) ? false : self::rangDeLaPhoto($origine, $livewire);
        $photo = $rang === false ? null : array_values(self::photos($livewire))[$rang];

        return is_string($photo) ? $photo : null;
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
        $nutriments = [];

        foreach (Nutriment::cases() as $nutriment) {
            $reference = ReferenceFood::nutrimentPour($nutriment, $libelle, 'g') ?? $aliment[$nutriment->cleOfficielle()];
            $nutriments[$nutriment->champ()] = $reference === null ? null : MealItem::grammes($reference, $quantite, 'g');
            $nutriments[$nutriment->value.'_reference'] = $reference;
        }

        $set('items', [...($get('items') ?? []), (string) Str::uuid() => self::avecDefauts([
            'label' => $libelle,
            'quantity' => $quantite,
            'unit' => 'g',
            'kcal' => MealItem::calories($kcal, $quantite, 'g'),
            'kcal_reference' => $kcal,
            ...$nutriments,
        ])]);
        self::reporterLeTotal($get, $set);
    }

    /**
     * Ajoute au repas un aliment de la table de l'utilisateur, scanné (FR-87). Ses
     * valeurs sont calculées quand la quantité est saisie.
     */
    private static function ajouterDeLaTable(ReferenceFood $aliment, Get $get, Set $set): void
    {
        $set('items', [...($get('items') ?? []), (string) Str::uuid() => [
            'label' => $aliment->label,
            'quantity' => null,
            'unit' => $aliment->kcal_per_100 === null ? ($aliment->cuillere() ?? 'portion') : 'g',
            'kcal' => null,
            'protein_g' => null,
        ]]);
        self::reporterLeTotal($get, $set);

        Notification::make()->success()->title('Aliment ajouté au repas')->body(sprintf('Indiquez la quantité de « %s ».', $aliment->label))->send();
    }

    /**
     * Poids total des photos d'un envoi, en Ko : Anthropic refuse une requête de
     * plus de 32 Mo, et le codage des images les alourdit d'un tiers.
     */
    private const POIDS_TOTAL_MAX_KO = 22 * 1024;

    /**
     * Taille admise par l'assistant pour une photo, en Ko.
     */
    private static function limiteAssistantKo(): int
    {
        return (int) config('laraskel-llm.images.taille_max_ko', 5120);
    }

    /**
     * Taille admise par le champ : celle de l'assistant, sauf si le repas a déjà
     * une photo plus lourde (10 Mo étaient admis), que le champ refuserait alors
     * d'afficher.
     */
    private static function tailleMaxKo(?Meal $repas): int
    {
        $disque = Storage::disk(Meal::DISQUE_PHOTOS);
        $tailles = array_map(fn (string $photo): int => $disque->exists($photo) ? (int) ceil($disque->size($photo) / 1024) : 0, $repas->photo_paths ?? []);

        return max([self::limiteAssistantKo(), ...$tailles]);
    }

    /**
     * Chemins absolus des photos à transmettre, sous leur rang dans le repas :
     * envois de la requête, ou photos déjà stockées dans le dossier de
     * l'utilisateur.
     *
     * @param  array<string, TemporaryUploadedFile|string>  $photos  toutes les photos du repas
     * @param  list<string>  $cles  clés de celles à transmettre
     * @param  bool  $ecarterLesLourdes  se passer des photos trop lourdes au lieu de refuser l'envoi
     * @return array{chemins: array<int, string>, ecartees: list<string>}
     *
     * @throws EchecLlm chemin hors du dossier de l'utilisateur (état substitué), fichier perdu, photos trop nombreuses ou trop lourdes
     */
    private static function cheminsPhotos(array $photos, array $cles, bool $ecarterLesLourdes = false): array
    {
        if (count($photos) > Meal::PHOTOS_MAX) {
            throw new EchecLlm(sprintf('Trop de photos : %d au plus par repas.', Meal::PHOTOS_MAX));
        }

        $chemins = [];
        $ecartees = [];
        $total = 0;

        foreach (array_keys($photos) as $rang => $cle) {
            if (! in_array($cle, $cles, true)) {
                continue;
            }

            $nom = 'Photo '.($rang + 1);
            $chemin = self::cheminAbsolu($photos[$cle], $nom);
            $poids = is_file($chemin) ? (int) ceil(filesize($chemin) / 1024) : 0;

            if ($poids <= self::limiteAssistantKo() && $total + $poids <= self::POIDS_TOTAL_MAX_KO) {
                $chemins[$rang] = $chemin;
                $total += $poids;
            } elseif ($ecarterLesLourdes) {
                $ecartees[] = $nom;
            } else {
                throw new EchecLlm(sprintf(
                    '%s trop lourde (%s Mo) : l\'assistant accepte %s Mo par photo et %s Mo par envoi. Supprimez-la, puis joignez-la à nouveau plus légère.',
                    $nom,
                    Nombre::decimal($poids / 1024),
                    Nombre::decimal(self::limiteAssistantKo() / 1024),
                    Nombre::decimal(self::POIDS_TOTAL_MAX_KO / 1024),
                ));
            }
        }

        return ['chemins' => $chemins, 'ecartees' => $ecartees];
    }

    /**
     * @throws EchecLlm
     */
    private static function cheminAbsolu(TemporaryUploadedFile|string $fichier, string $nom): string
    {
        if ($fichier instanceof TemporaryUploadedFile) {
            return $fichier->getRealPath() ?: throw new EchecLlm("{$nom} non reçue : retirez-la et joignez-la à nouveau.");
        }

        if (! PhotoPrivee::estDans($fichier, Meal::dossierPhotos((int) Auth::id()))) {
            throw new EchecLlm("{$nom} non reconnue : retirez-la et joignez-la à nouveau.");
        }

        return Storage::disk(Meal::DISQUE_PHOTOS)->path($fichier);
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
     * Calories et nutriments de la quantité saisie. Une valeur de référence connue
     * (table ou estimation) est recalculée ; à défaut, un champ vide est rempli
     * d'après les tables. Les calories exigent le nom exact, car elles comptent
     * dans le budget ; les nutriments admettent un nom approchant, affiché.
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

            foreach (Nutriment::cases() as $nutriment) {
                if ($libelle !== '' && blank($get($nutriment->champ())) && ! is_numeric($get($nutriment->value.'_reference'))) {
                    $proposition = self::estimateur($nutriment)->proposer($libelle, $unite);
                    $set($nutriment->value.'_reference', $proposition['valeur'] ?? null);
                    $set($nutriment->value.'_source', $proposition === null ? null : sprintf('« %s » (%s)', $proposition['nom'], $proposition['officiel'] ? 'table officielle' : 'votre table'));
                }
            }

            if (is_numeric($get('kcal_reference'))) {
                $set('kcal', MealItem::calories((float) $get('kcal_reference'), $quantite, $unite));
            }

            foreach (Nutriment::cases() as $nutriment) {
                if (is_numeric($get($nutriment->value.'_reference'))) {
                    $set($nutriment->champ(), MealItem::grammes((float) $get($nutriment->value.'_reference'), $quantite, $unite));
                }
            }
        }

        self::reporterLeTotal($get, $set, '../../');
    }

    /**
     * Aliment choisi avant sa quantité : s'il n'est connu que par portion, l'unité
     * passe du gramme à la portion, ou à la cuillère qu'elle désigne. Une quantité
     * déjà saisie garde son unité : 30 g ne deviennent pas 30 portions.
     */
    private static function adapterLUnite(Get $get, Set $set): void
    {
        if (filled($get('quantity')) || ! in_array($get('unit'), MealItem::UNITES_POUR_100, true)) {
            return;
        }

        $aliment = ReferenceFood::duLibelle((string) $get('label'));

        if ($aliment !== null && $aliment->kcal_per_100 === null && $aliment->kcal_per_unit !== null) {
            $set('unit', $aliment->cuillere() ?? 'portion');
        }
    }

    /**
     * Explication affichée quand l'aliment est dans la table de l'utilisateur mais
     * sans valeur pour l'unité choisie ; `null` si rien n'est à signaler.
     */
    private static function caloriesIncalculables(Get $get): ?string
    {
        $unite = (string) $get('unit');

        if (filled($get('kcal')) || (float) $get('quantity') <= 0 || $unite === '') {
            return null;
        }

        $aliment = ReferenceFood::duLibelle((string) $get('label'));

        if ($aliment === null || $aliment->valeur($unite, 'kcal') !== null) {
            return null;
        }

        return match (true) {
            $aliment->kcal_per_unit !== null => sprintf('Pas de valeur pour 100 g dans votre table : choisissez l\'unité « %s » ou saisissez les calories.', MealItem::UNITES[$aliment->cuillere() ?? 'portion']),
            $aliment->kcal_per_100 !== null => 'Pas de valeur par portion dans votre table : choisissez l\'unité « g » ou saisissez les calories.',
            default => 'Pas de calories dans votre table pour cet aliment : saisissez-les.',
        };
    }

    /**
     * Quantité modifiée : les calories et les nutriments suivent, même saisies à
     * la main ou venues d'un repas enregistré. Leur valeur de référence, alors
     * inconnue, est déduite de l'ancienne quantité ; sans elle, ou si l'unité
     * vient de changer (200 g → 1 portion), la valeur affichée est celle de la
     * nouvelle quantité.
     */
    private static function suivreLaQuantite(Get $get, Set $set, float $ancienne): void
    {
        foreach (self::VALEURS as $prefixe => $champ) {
            $base = $ancienne > 0 && ! $get($prefixe.'_unite_changee') ? $ancienne : (float) $get('quantity');

            if ($base <= 0) {
                continue;
            }

            if (is_numeric($get($champ)) && ! is_numeric($get($prefixe.'_reference'))) {
                $set($prefixe.'_reference', self::referenceDeLaTable($get, $prefixe, $base, (string) $get('unit')) ?? MealItem::reference((float) $get($champ), $base, (string) $get('unit')));
            }

            $set($prefixe.'_unite_changee', false);
        }

        self::proposerLesValeurs($get, $set);
    }

    /**
     * Unité modifiée, quantité gardée : les calories et les nutriments suivent.
     * Une valeur venue des tables y est relue pour la nouvelle unité ; une autre
     * est convertie entre masse, volume et cuillères. Vers ou depuis une pièce ou
     * une portion, rien ne se convertit : la valeur de la table de l'utilisateur
     * s'applique, sinon celle de la ligne est gardée et signalée.
     */
    private static function suivreLUnite(Get $get, Set $set, string $ancienne): void
    {
        $libelle = trim((string) $get('label'));
        $unite = (string) $get('unit');
        $quantite = (float) $get('quantity');

        foreach (self::VALEURS as $prefixe => $champ) {
            $remplie = is_numeric($get($champ));
            $origine = filled($get($prefixe.'_source'));
            $reference = null;

            // une valeur déjà gardée d'une autre unité ne dit rien de l'ancienne
            if (! $get($prefixe.'_unite_changee')) {
                $reference = match (true) {
                    is_numeric($get($prefixe.'_reference')) => (float) $get($prefixe.'_reference'),
                    $remplie && $quantite > 0 => MealItem::reference((float) $get($champ), $quantite, $ancienne),
                    default => null,
                };
                $origine = $origine || ($remplie && $quantite > 0 && self::referenceDeLaTable($get, $prefixe, $quantite, $ancienne) !== null);
            }

            $convertie = $reference === null ? null : MealItem::convertirReference($reference, $ancienne, $unite);
            $relue = $unite !== '' && match (true) {
                $origine => self::valeurDesTables($libelle, $prefixe, $unite) !== null,
                $convertie === null && $quantite > 0 => ($prefixe === 'kcal' ? ReferenceFood::valeurPour($libelle, $unite) : ReferenceFood::nutrimentPour(Nutriment::from($prefixe), $libelle, $unite)) !== null,
                default => false,
            };
            $defaut = $get($prefixe.'_defaut');

            // vidé, le champ est rempli d'après les tables par proposerLesValeurs()
            if ($relue || ($convertie === null && filled($get($prefixe.'_source')))) {
                $set($champ, null);
                $convertie = null;
                $remplie = false;
            }

            $set($prefixe.'_reference', $convertie);
            $set($prefixe.'_source', null);

            if (in_array($prefixe, self::SAISIES, true)) {
                $set($prefixe.'_defaut', $relue || ! is_numeric($defaut) ? null : MealItem::convertirReference((float) $defaut, $ancienne, $unite));
            }

            $set($prefixe.'_unite_changee', $remplie && $convertie === null);
        }

        self::proposerLesValeurs($get, $set);
    }

    /**
     * Invitation à vérifier une valeur gardée malgré un changement d'unité.
     *
     * @param  'kcal'|'protein'  $prefixe
     */
    private static function valeurAVerifier(Get $get, string $prefixe, string $champ): ?string
    {
        return $get($prefixe.'_unite_changee') && filled($get($champ))
            ? 'Valeur de l\'ancienne unité, impossible à convertir : indiquez la nouvelle quantité ou corrigez-la.'
            : null;
    }

    /**
     * Valeur que les tables proposent pour cet aliment et cette unité, `null`
     * sinon : nom exact pour les calories, approchant admis pour les nutriments.
     *
     * @param  'kcal'|value-of<Nutriment>  $nature
     */
    private static function valeurDesTables(string $libelle, string $nature, string $unite): ?float
    {
        return match (true) {
            $libelle === '' => null,
            $nature === 'kcal' => ReferenceFood::valeurPour($libelle, $unite),
            default => self::estimateur(Nutriment::from($nature))->proposer($libelle, $unite)['valeur'] ?? null,
        };
    }

    /**
     * Valeur de la table, si celle de la ligne en vient : plus juste que la
     * valeur déduite d'un nombre arrondi. `null` sinon.
     *
     * @param  'kcal'|value-of<Nutriment>  $nature
     */
    private static function referenceDeLaTable(Get $get, string $nature, float $quantite, string $unite): ?float
    {
        $valeur = self::valeurDesTables(trim((string) $get('label')), $nature, $unite);

        if ($valeur === null) {
            return null;
        }

        $identique = $nature === 'kcal'
            ? MealItem::calories($valeur, $quantite, $unite) === (int) $get('kcal')
            : MealItem::grammes($valeur, $quantite, $unite) === round((float) $get(self::VALEURS[$nature]), 1);

        return $identique ? $valeur : null;
    }

    /**
     * Calories ou protéines modifiées à la main. Une valeur saisie remplace
     * l'estimation ; un champ vidé reprend sa valeur par défaut : celle de
     * l'assistant ou de la table officielle, sinon celle que donnent les tables.
     *
     * @param  'kcal'|'protein'  $prefixe
     */
    private static function reprendreLaSaisie(Get $get, Set $set, string $prefixe, string $champ): void
    {
        $vide = blank($get($champ));
        $set($prefixe.'_reference', $vide ? $get($prefixe.'_defaut') : null);
        $set($prefixe.'_source', null);
        // la valeur vaut désormais pour la quantité et l'unité affichées
        $set($prefixe.'_unite_changee', false);

        if ($vide) {
            self::proposerLesValeurs($get, $set);

            return;
        }

        self::reporterLeTotal($get, $set, '../../');
    }

    private static function estimateur(Nutriment $nutriment): NutrientEstimator
    {
        return new NutrientEstimator(ReferenceFood::query()->get(), $nutriment);
    }

    /**
     * Glucides, lipides et fibres d'une ligne (FR-83) et leurs valeurs de travail :
     * calculés, jamais saisis.
     *
     * @return list<Hidden>
     */
    private static function champsDeduits(): array
    {
        $champs = [];

        foreach (Nutriment::deduits() as $nutriment) {
            array_push(
                $champs,
                Hidden::make($nutriment->champ())->dehydrateStateUsing(fn (mixed $state): ?float => is_numeric($state) ? max(0.0, min(9999.0, round((float) $state, 1))) : null),
                Hidden::make($nutriment->value.'_reference')->dehydrated(false),
                Hidden::make($nutriment->value.'_source')->dehydrated(false),
                Hidden::make($nutriment->value.'_unite_changee')->dehydrated(false),
            );
        }

        return $champs;
    }

    /**
     * Ligne affichée sous un aliment ; `null` tant qu'il n'a ni nom ni valeur.
     */
    private static function nutrimentsDeLAliment(Get $get): ?string
    {
        $ligne = ['label' => $get('label')];
        $sources = [];

        foreach (Nutriment::deduits() as $nutriment) {
            $ligne[$nutriment->champ()] = $get($nutriment->champ());
            $sources[] = is_numeric($get($nutriment->champ())) ? $get($nutriment->value.'_source') : null;
        }

        $resume = NutrimentsDuRepas::resume([$ligne]);

        if ($resume === null) {
            return filled($ligne['label']) ? 'Glucides, lipides et fibres inconnus' : null;
        }

        $inconnus = array_filter(Nutriment::deduits(), fn (Nutriment $nutriment): bool => ! is_numeric($ligne[$nutriment->champ()]));
        // un aliment de la table de l'utilisateur, sous son propre nom, n'a pas besoin d'être cité
        $sources = array_filter(array_unique(array_filter($sources)), fn (string $source): bool => ReferenceFood::normaliser($source) !== ReferenceFood::normaliser(sprintf('« %s » (votre table)', trim((string) $ligne['label']))));

        return implode(' · ', [$resume, ...array_map(fn (Nutriment $nutriment): string => $nutriment->libelle().' ?', $inconnus)])
            .($sources === [] ? '' : ', d\'après '.implode(' et ', $sources));
    }

    /**
     * Totaux du repas, et aliments dont une valeur manque.
     *
     * @param  array<array<string, mixed>>  $lignes
     */
    private static function nutrimentsDuRepas(array $lignes): string
    {
        $resume = NutrimentsDuRepas::resume($lignes);

        if ($resume === null) {
            return 'Glucides, lipides et fibres inconnus pour tous les aliments : complétez-les dans votre table de référence.';
        }

        $inconnus = NutrimentsDuRepas::inconnus($lignes);

        return $resume.'.'.($inconnus === [] ? '' : ' Valeurs inconnues, non comptées : '.implode(', ', $inconnus).'.');
    }

    /**
     * Retient les valeurs de référence d'une ligne comme valeurs par défaut.
     *
     * @param  array<string, mixed>  $ligne
     * @return array<string, mixed>
     */
    private static function avecDefauts(array $ligne): array
    {
        return [...$ligne, 'kcal_defaut' => $ligne['kcal_reference'] ?? null, 'protein_defaut' => $ligne['protein_reference'] ?? null];
    }

    /**
     * Aliment renommé : la valeur de référence ne vaut plus. Un
     * champ rempli d'après les tables est vidé pour l'être à nouveau ; une valeur
     * saisie, ou estimée par l'assistant, est gardée, et suit ensuite la quantité.
     * Glucides, lipides et fibres, que l'utilisateur ne peut pas corriger ici, sont
     * toujours recalculés : ceux d'un autre aliment ne doivent pas rester.
     */
    private static function oublierLaReference(Get $get, Set $set): void
    {
        foreach (self::VALEURS as $prefixe => $champ) {
            $saisie = in_array($prefixe, self::SAISIES, true);

            if (! $saisie || filled($get($prefixe.'_source'))) {
                $set($champ, null);
            }

            $set($prefixe.'_reference', null);
            $set($prefixe.'_source', null);

            if ($saisie) {
                $set($prefixe.'_defaut', null);
            }
        }

        self::proposerLesValeurs($get, $set);
    }

    /**
     * Total après un retrait d'aliments par l'application : s'il n'en reste
     * aucun, l'ancienne somme ne vaut plus et le total est à saisir.
     */
    private static function reporterOuViderLeTotal(Get $get, Set $set): void
    {
        if (blank($get('items'))) {
            foreach (['estimated_kcal', 'protein_g', 'proteines_calculees'] as $champ) {
                $set($champ, null);
            }

            return;
        }

        self::reporterLeTotal($get, $set);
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
