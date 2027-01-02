<?php

namespace App\Filament\App\Pages;

use App\Assistant\ConseilObjectifs;
use App\Exceptions\DonneesInsuffisantes;
use App\Models\Goal;
use App\Models\Profile;
use App\Models\TrackingSettings;
use App\Services\CalorieBudget;
use App\Services\DetailBudget;
use App\Services\Nombre;
use App\Services\WeightTrend;
use BackedEnum;
use Closure;
use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\TextInput;
use Filament\Infolists\Components\TextEntry;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Table;
use Illuminate\Support\Facades\Auth;
use Laraskel\Llm\EchecLlm;
use Livewire\Attributes\Locked;
use UnitEnum;

/**
 * Objectifs (FR-6 à FR-10) : d'abord le but (poids cible, rythme) et le budget
 * calculé qui en découle, puis les valeurs quotidiennes, saisies ou remplies par
 * ce calcul ou par l'assistant (FR-69), enfin l'historique. Chaque enregistrement
 * crée un nouvel objectif ; l'ancien reste consultable jusqu'à sa suppression (FR-9).
 *
 * @property-read Schema $form
 */
class Objectifs extends Page implements HasTable
{
    use InteractsWithTable;

    /**
     * Valeurs que l'assistant peut déconseiller de fixer.
     */
    private const LIBELLES_FACULTATIFS = [
        'calorie_target_kcal' => 'calories visées',
        'protein_target_g' => 'apport protéique cible',
        'protein_minimum_g' => 'protéines minimum',
    ];

    protected static ?string $slug = 'objectifs';

    protected static ?string $title = 'Objectifs';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedFlag;

    protected static string|UnitEnum|null $navigationGroup = 'Suivi';

    protected static ?string $navigationLabel = 'Objectifs';

    protected static ?int $navigationSort = 3;

    protected string $view = 'filament.app.pages.objectifs';

    /** @var array<string, mixed>|null */
    public ?array $data = [];

    /**
     * Dernier conseil de l'assistant (FR-69), déjà reporté dans les champs : ses
     * raisons, et ce que les champs contenaient avant lui.
     *
     * @var array{raisons: string, mention: string, avant: array<string, mixed>}|null
     */
    #[Locked]
    public ?array $conseil = null;

    public function mount(): void
    {
        $this->form->fill($this->valeursDeDepart());
    }

    /**
     * Valeurs de l'objectif en vigueur, à défaut le rythme habituel et son budget.
     *
     * @return array<string, mixed>
     */
    private function valeursDeDepart(): array
    {
        $courant = Goal::courant();
        $rythme = $courant !== null ? (float) $courant->target_rate_kg_per_week : CalorieBudget::RYTHME_PAR_DEFAUT;

        return [
            'effective_from' => now()->toDateString(),
            'target_weight_kg' => $courant?->target_weight_kg,
            'target_rate_kg_per_week' => $rythme,
            'daily_calorie_budget' => $courant !== null ? $courant->daily_calorie_budget : $this->proposition($rythme)?->budget,
            'calorie_target_kcal' => $courant?->calorie_target_kcal,
            'protein_target_g' => $courant?->protein_target_g,
            'protein_minimum_g' => $courant?->protein_minimum_g,
        ];
    }

    public function form(Schema $schema): Schema
    {
        return $schema
            ->statePath('data')
            ->components([
                Section::make('1. Votre but')
                    ->key('proposition')
                    ->description('Dites où vous voulez aller : le budget en découle. Estimation de départ (Mifflin-St Jeor × niveau d\'activité − déficit du rythme visé), à ajuster sur vos données réelles lors des bilans.')
                    ->columns(['default' => 2, 'lg' => 4])
                    ->afterHeader([
                        Action::make('oublierMaintenance')
                            ->label('Revenir à l\'estimation théorique')
                            ->color('gray')
                            ->visible(fn (): bool => $this->maintenanceAdoptee() !== null)
                            ->requiresConfirmation()
                            ->modalDescription('La maintenance retenue lors d\'un bilan ne sera plus utilisée pour proposer un budget.')
                            ->action(function (): void {
                                TrackingSettings::courants()->fill(['estimated_maintenance_kcal' => null])->save();
                                Notification::make()->success()->title('Estimation théorique rétablie')->send();
                            }),
                    ])
                    ->schema([
                        TextInput::make('target_weight_kg')
                            ->label('Poids cible')
                            ->suffix('kg')
                            ->columnSpan(['default' => 2])
                            ->numeric()
                            ->minValue(30)
                            ->maxValue(300)
                            ->step(0.1)
                            ->required()
                            ->validationMessages(['required' => 'Indiquez votre poids cible, en kg.']),
                        TextInput::make('target_rate_kg_per_week')
                            ->label('Rythme visé')
                            ->suffix('kg / semaine')
                            ->columnSpan(['default' => 2])
                            ->helperText('Perte hebdomadaire visée ; 0 pour maintenir votre poids. Laissez vide pour que l\'assistant en propose un.')
                            ->numeric()
                            ->minValue(0)
                            ->maxValue(ConseilObjectifs::RYTHME_MAX)
                            ->step(0.05)
                            ->required()
                            ->live(debounce: 500)
                            ->validationMessages(['required' => 'Indiquez votre rythme visé, 0 pour maintenir votre poids.', 'max' => 'Un rythme de plus de 1,5 kg par semaine n\'est pas raisonnable sans suivi médical.']),
                        TextEntry::make('metabolisme')
                            ->label('Métabolisme de base')
                            ->state(fn (): string => $this->kcal($this->propositionCourante()?->metabolismeDeBase)),
                        TextEntry::make('maintenance')
                            ->label('Maintenance estimée')
                            ->state(fn (): string => $this->kcal($this->propositionCourante()?->maintenance))
                            ->helperText(fn (): ?string => $this->maintenanceAdoptee() === null ? null : 'Observée sur vos données, retenue lors d\'un bilan.'),
                        TextEntry::make('deficit')
                            ->label('Déficit (rythme visé)')
                            ->state(fn (): string => $this->kcal($this->propositionCourante()?->deficit, signe: '− ')),
                        TextEntry::make('budget')
                            ->label('Budget calculé')
                            ->weight('bold')
                            ->state(fn (): string => $this->kcal($this->propositionCourante()?->budget))
                            ->helperText(fn (): ?string => $this->propositionCourante()?->plancherApplique
                                ? 'Relevé au minimum conseillé sans suivi médical.'
                                : null),
                        TextEntry::make('erreurCalcul')
                            ->hiddenLabel()
                            ->color('danger')
                            ->columnSpanFull()
                            ->visible(fn (): bool => $this->erreurCalcul() !== null)
                            ->state(fn (): ?string => $this->erreurCalcul()),
                    ]),
                Section::make('2. Vos valeurs quotidiennes')
                    ->key('objectif')
                    ->description('Saisissez vos valeurs, ou faites-les remplir par le calcul ou par l\'assistant. Rien n\'est enregistré avant « Enregistrer l\'objectif » ; l\'objectif précédent reste dans l\'historique.')
                    ->afterHeader([
                        Action::make('utiliserBudgetPropose')
                            ->label('Utiliser le budget calculé')
                            ->disabled(fn (): bool => $this->propositionCourante() === null)
                            ->action(function (Set $set): void {
                                $set('daily_calorie_budget', $this->propositionCourante()?->budget);
                            }),
                        Action::make('demanderConseil')
                            ->label('Demander conseil à l\'assistant')
                            ->icon(Heroicon::OutlinedSparkles)
                            ->action(fn () => $this->demanderConseil()),
                    ])
                    ->columns(2)
                    ->schema([
                        Section::make('Conseil de l\'assistant')
                            ->key('conseil')
                            ->description('Ses valeurs sont dans les champs ci-dessous : gardez-les, modifiez-les ou revenez aux vôtres.')
                            ->visible(fn (): bool => $this->conseil !== null)
                            ->columnSpanFull()
                            ->afterHeader([
                                Action::make('revenirAMesValeurs')
                                    ->label('Revenir à mes valeurs')
                                    ->color('gray')
                                    ->action(function (): void {
                                        $this->data = [...$this->data ?? [], ...$this->conseil['avant'] ?? []];
                                        $this->conseil = null;
                                        Notification::make()->success()->title('Vos valeurs sont rétablies')->send();
                                    }),
                            ])
                            ->schema([
                                TextEntry::make('conseilRaisons')
                                    ->hiddenLabel()
                                    ->state(fn (): string => $this->conseil['raisons'] ?? '')
                                    ->helperText(fn (): ?string => $this->conseil['mention'] ?? null),
                            ]),
                        TextInput::make('daily_calorie_budget')
                            ->label('Budget calorique quotidien')
                            ->suffix('kcal')
                            ->helperText('Plafond à tenir la plupart des jours.')
                            ->numeric()
                            ->integer()
                            ->minValue(ConseilObjectifs::KCAL_MIN)
                            ->maxValue(ConseilObjectifs::KCAL_MAX)
                            ->required()
                            ->validationMessages(['required' => 'Indiquez votre budget quotidien, ou cliquez sur « Utiliser le budget calculé ».']),
                        TextInput::make('calorie_target_kcal')
                            ->label('Calories visées')
                            ->suffix('kcal')
                            ->helperText('Facultatif : objectif souple, sous le budget. Le manquer un jour n\'est pas un échec.')
                            ->numeric()
                            ->integer()
                            ->minValue(ConseilObjectifs::KCAL_MIN)
                            ->rule(self::auPlus('daily_calorie_budget', 'Les calories visées ne peuvent pas dépasser le budget quotidien.')),
                        TextInput::make('protein_target_g')
                            ->label('Apport protéique cible')
                            ->suffix('g / jour')
                            ->numeric()
                            ->integer()
                            ->helperText('Facultatif : ce que vous visez.')
                            ->minValue(ConseilObjectifs::PROTEINES_MIN)
                            ->maxValue(ConseilObjectifs::PROTEINES_MAX),
                        TextInput::make('protein_minimum_g')
                            ->label('Protéines minimum')
                            ->suffix('g / jour')
                            ->helperText('Facultatif : à respecter en moyenne sur 7 jours, sous l\'apport cible.')
                            ->numeric()
                            ->integer()
                            ->minValue(ConseilObjectifs::PROTEINES_MIN)
                            ->maxValue(ConseilObjectifs::PROTEINES_MAX)
                            ->rule(self::auPlus('protein_target_g', 'Le minimum de protéines ne peut pas dépasser l\'apport cible.')),
                        DatePicker::make('effective_from')
                            ->label('En vigueur à partir du')
                            ->maxDate(now())
                            ->required(),
                    ]),
            ]);
    }

    public function table(Table $table): Table
    {
        return $table
            ->query(Goal::query()->orderByDesc('effective_from')->orderByDesc('id'))
            ->heading('Historique des objectifs')
            ->emptyStateHeading('Aucun objectif enregistré')
            ->emptyStateDescription('Votre premier objectif apparaîtra ici ; chaque changement ajoute une ligne.')
            ->columns([
                TextColumn::make('effective_from')->label('Depuis le')->date('d/m/Y'),
                TextColumn::make('target_weight_kg')->label('Cible')->suffix(' kg')->numeric(1, ',', ' '),
                TextColumn::make('target_rate_kg_per_week')->label('Rythme')->suffix(' kg/sem.')->numeric(2, ',', ' ')->visibleFrom('md'),
                TextColumn::make('daily_calorie_budget')->label('Budget')->suffix(' kcal')->numeric(0, ',', ' '),
                TextColumn::make('calorie_target_kcal')->label('Visé')->suffix(' kcal')->numeric(0, ',', ' ')->placeholder('—')->visibleFrom('md'),
                TextColumn::make('protein_target_g')->label('Protéines')->suffix(' g')->placeholder('—')->visibleFrom('md'),
                TextColumn::make('protein_minimum_g')->label('Prot. min.')->suffix(' g')->placeholder('—')->visibleFrom('md'),
                TextColumn::make('indicative_target_date')
                    ->label('Date indicative')
                    ->visibleFrom('md')
                    ->date('d/m/Y')
                    ->placeholder('—')
                    ->tooltip('Calculée à partir du rythme visé ; non contractuelle.'),
            ])
            ->recordActions([
                DeleteAction::make()
                    ->iconButton()
                    ->tooltip('Supprimer')
                    ->modalHeading('Supprimer cet objectif ?')
                    ->modalDescription(fn (Goal $record): string => self::effetDeLaSuppression($record))
                    ->using(fn (Goal $record): bool => $this->supprimer($record))
                    ->successNotificationTitle('Objectif supprimé'),
            ]);
    }

    /**
     * Ce que change la suppression : l'objectif précédent reprend, et les jours
     * passés se comparent à l'objectif restant.
     */
    private static function effetDeLaSuppression(Goal $objectif): string
    {
        $courant = Goal::courant();
        $suivant = Goal::query()->whereKeyNot($objectif->id)->latest('effective_from')->latest('id')->first();

        return match (true) {
            $suivant === null => 'C\'est votre seul objectif : sans lui, Miam n\'affiche plus de budget, jusqu\'à ce que vous en enregistriez un autre.',
            $courant?->is($objectif) === true => sprintf('C\'est votre objectif en vigueur : celui du %s (%s kcal) reprendra.', $suivant->effective_from->format('d/m/Y'), Nombre::entier($suivant->daily_calorie_budget)),
            default => 'Votre objectif en vigueur ne change pas.',
        }.' Les jours passés qui dépendaient de cet objectif seront comparés à un autre, ou à aucun s\'il n\'en reste pas. Cette suppression est définitive.';
    }

    /**
     * Supprime l'objectif. Le formulaire suit l'objectif en vigueur s'il n'a pas
     * été modifié ; une saisie en cours est gardée.
     */
    private function supprimer(Goal $objectif): bool
    {
        $intact = true;

        foreach ($this->valeursDeDepart() as $champ => $valeur) {
            $saisi = $this->data[$champ] ?? null;
            $intact = $intact && ($champ === 'effective_from' || (is_numeric($saisi) ? (float) $saisi : null) === (is_numeric($valeur) ? (float) $valeur : null));
        }

        $supprime = (bool) $objectif->delete();

        if ($supprime && $intact) {
            $this->form->fill($this->valeursDeDepart());
        }

        return $supprime;
    }

    public function enregistrer(): void
    {
        $donnees = $this->form->getState();
        $poids = $this->poidsActuel();

        $objectif = Goal::create([
            ...$donnees,
            'indicative_target_date' => $poids === null ? null : CalorieBudget::dateCibleIndicative(
                $poids,
                (float) $donnees['target_weight_kg'],
                (float) $donnees['target_rate_kg_per_week'],
            ),
        ]);

        Notification::make()
            ->success()
            ->title('Objectif enregistré')
            ->body($objectif->indicative_target_date === null
                ? null
                : 'Date cible indicative, non contractuelle : '.$objectif->indicative_target_date->format('d/m/Y').'.')
            ->send();

        $this->conseil = null;
        $this->resetTable();
    }

    /**
     * Fait remplir les valeurs par l'assistant, pour le poids cible saisi (FR-69) ;
     * il propose aussi le rythme si ce champ est vide. Assistant indisponible :
     * message explicite, et la saisie reste inchangée.
     */
    private function demanderConseil(): void
    {
        $poidsCible = $this->data['target_weight_kg'] ?? null;
        $rythme = $this->rythmeSaisi();

        try {
            if (! is_numeric($poidsCible)) {
                throw new EchecLlm('Indiquez d\'abord votre poids cible : le conseil en dépend. Le rythme visé peut rester vide, l\'assistant en proposera un.');
            }

            if ($rythme !== null && ($rythme < 0 || $rythme > ConseilObjectifs::RYTHME_MAX)) {
                throw new EchecLlm('Corrigez d\'abord votre rythme visé : de 0 à '.Nombre::decimal(ConseilObjectifs::RYTHME_MAX).' kg par semaine, ou rien pour que l\'assistant en propose un.');
            }

            $conseil = app(ConseilObjectifs::class)->conseiller(
                Auth::user() ?? throw new EchecLlm('Session expirée : reconnectez-vous pour utiliser l\'assistant.'),
                (float) $poidsCible,
                $rythme,
                $this->proposition($rythme ?? 0.0),
            );
        } catch (EchecLlm $echec) {
            Notification::make()
                ->danger()
                ->title('Conseil impossible')
                ->body($echec->getMessage()."\nVous pouvez saisir vos objectifs vous-même.")
                ->persistent()
                ->send();

            return;
        }

        $avant = array_intersect_key($this->data ?? [], $conseil->valeurs);
        $vides = array_keys(array_filter($conseil->valeurs, fn (int|float|null $valeur, string $champ): bool => $valeur === null && is_numeric($avant[$champ] ?? null), ARRAY_FILTER_USE_BOTH));

        $this->data = [...$this->data ?? [], ...$conseil->valeurs];
        $this->conseil = [
            'raisons' => implode(' ', array_filter([
                $conseil->explication,
                $conseil->avertissement,
                $vides === [] ? null : 'Non conseillé, champ vidé : '.implode(', ', array_map(fn (string $champ): string => self::LIBELLES_FACULTATIFS[$champ], $vides)).'.',
            ])),
            'mention' => $conseil->mention,
            'avant' => $avant,
        ];
        $this->resetErrorBag();

        Notification::make()->success()->title('Conseil reçu')->body('Les champs sont remplis, modifiez-les au besoin. Rien n\'est enregistré.')->send();
    }

    /**
     * Rythme du formulaire, `null` s'il est vide.
     */
    private function rythmeSaisi(): ?float
    {
        $rythme = $this->data['target_rate_kg_per_week'] ?? null;

        return is_numeric($rythme) ? (float) $rythme : null;
    }

    /**
     * Règle : la valeur ne dépasse pas celle d'un autre champ, s'il est rempli.
     */
    private static function auPlus(string $autreChamp, string $message): Closure
    {
        return fn (Get $get): Closure => function (string $attribut, mixed $valeur, Closure $echouer) use ($get, $autreChamp, $message): void {
            if (is_numeric($get($autreChamp)) && (int) $valeur > (int) $get($autreChamp)) {
                $echouer($message);
            }
        };
    }

    /**
     * Budget proposé pour le rythme saisi dans le formulaire.
     */
    public function propositionCourante(): ?DetailBudget
    {
        $rythme = $this->rythmeSaisi();

        return $rythme === null ? null : $this->proposition($rythme);
    }

    /**
     * Ce qui empêche le calcul (profil incomplet, aucun poids connu, rythme vide), `null` sinon.
     */
    public function erreurCalcul(): ?string
    {
        try {
            $this->calculer($this->rythmeSaisi() ?? 0.0);
        } catch (DonneesInsuffisantes $exception) {
            return $exception->getMessage();
        }

        return $this->rythmeSaisi() === null ? 'Indiquez votre rythme visé pour calculer un budget, ou demandez conseil à l\'assistant, qui en proposera un.' : null;
    }

    private function proposition(float $rythme): ?DetailBudget
    {
        try {
            return $this->calculer($rythme);
        } catch (DonneesInsuffisantes) {
            return null;
        }
    }

    /**
     * @throws DonneesInsuffisantes
     */
    private function calculer(float $rythme): DetailBudget
    {
        $poids = $this->poidsActuel();

        if ($poids === null) {
            throw new DonneesInsuffisantes('Le budget calorique ne peut pas être calculé : saisissez une pesée dans « Pesées », ou votre poids de départ dans « Mon profil ».');
        }

        return CalorieBudget::calculer(Profile::query()->first(), $poids, $rythme, maintenanceObservee: $this->maintenanceAdoptee());
    }

    /**
     * Maintenance retenue lors d'un bilan (FR-40), `null` pour l'estimation théorique.
     */
    private function maintenanceAdoptee(): ?int
    {
        return TrackingSettings::courants()->estimated_maintenance_kcal;
    }

    /**
     * Dernier poids pesé, à défaut le poids de départ du profil.
     */
    private function poidsActuel(): ?float
    {
        $poids = once(fn (): ?float => WeightTrend::utilisateurCourant()->dernierPoids());
        $depart = Profile::query()->value('start_weight_kg');

        return $poids ?? ($depart === null ? null : (float) $depart);
    }

    private function kcal(?int $valeur, string $signe = ''): string
    {
        return $valeur === null ? '—' : $signe.Nombre::entier($valeur).' kcal';
    }
}
