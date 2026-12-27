<?php

namespace App\Filament\App\Pages;

use App\Assistant\ConseilObjectifs;
use App\Enums\DecisionBilan;
use App\Exceptions\DonneesInsuffisantes;
use App\Filament\App\Resources\JournalEntries\JournalEntryResource;
use App\Models\Goal;
use App\Models\Profile;
use App\Models\Review;
use App\Models\TrackingSettings;
use App\Services\CalorieBudget;
use App\Services\LoggingRegularity;
use App\Services\Nombre;
use App\Services\PeriodicReview;
use App\Services\ReviewRecorder;
use App\Services\ReviewSchedule;
use App\Services\WeightTrend;
use BackedEnum;
use Carbon\CarbonImmutable;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Radio;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Locked;
use UnitEnum;

/**
 * Bilan périodique (CU-3, FR-37 à FR-43) : ce que montrent les données de la
 * période, l'ajustement proposé, puis la décision de l'utilisateur, consignée au
 * journal avec la date du bilan suivant.
 *
 * @property-read Schema $form
 */
class Bilan extends Page
{
    protected static ?string $slug = 'bilan';

    protected static ?string $title = 'Bilan';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedClipboardDocumentCheck;

    protected static string|UnitEnum|null $navigationGroup = 'Suivi';

    protected static ?string $navigationLabel = 'Bilan';

    protected static ?int $navigationSort = 5;

    protected string $view = 'filament.app.pages.bilan';

    /** @var array<string, mixed>|null */
    public ?array $data = [];

    /**
     * Budget proposé à l'ouverture : c'est lui, et non un recalcul, que
     * l'utilisateur accepte.
     */
    #[Locked]
    public ?int $budgetPropose = null;

    public static function getNavigationBadge(): ?string
    {
        return ReviewSchedule::utilisateurCourant()->estDu(CarbonImmutable::today()) ? 'À faire' : null;
    }

    public static function getNavigationBadgeColor(): string
    {
        return 'warning';
    }

    public function mount(): void
    {
        $this->budgetPropose = $this->bilan()?->budgetPropose();

        $this->form->fill([
            'decision' => $this->budgetPropose === null ? DecisionBilan::Conserver->value : null,
            'budget' => $this->budgetPropose ?? Goal::courant()?->daily_calorie_budget,
            'calories_visees' => $this->budgetPropose === null ? Goal::courant()?->calorie_target_kcal : $this->bilan()?->viseesPour($this->budgetPropose),
            'adopter_maintenance' => false,
            'prochain' => ReviewSchedule::utilisateurCourant()->apres(CarbonImmutable::today())->toDateString(),
        ]);
    }

    public function form(Schema $schema): Schema
    {
        return $schema
            ->statePath('data')
            ->components([
                Radio::make('decision')
                    ->label('Budget calorique quotidien')
                    ->options(fn (): array => $this->decisions())
                    ->required()
                    ->live()
                    ->afterStateUpdated(fn (Get $get, Set $set, ?string $state) => $set('calories_visees', $this->bilan()?->viseesPour(
                        (int) ($state === DecisionBilan::Accepter->value ? $this->budgetPropose : $get('budget')),
                    )))
                    ->validationMessages(['required' => 'Choisissez si vous acceptez, modifiez ou refusez l\'ajustement proposé.']),
                TextInput::make('budget')
                    ->label('Votre budget')
                    ->suffix('kcal')
                    ->numeric()
                    ->integer()
                    ->minValue(800)
                    ->maxValue(6000)
                    ->required()
                    ->live(onBlur: true)
                    ->afterStateUpdated(fn (Set $set, mixed $state) => is_numeric($state) ? $set('calories_visees', $this->bilan()?->viseesPour((int) $state)) : null)
                    ->visible(fn (Get $get): bool => $get('decision') === DecisionBilan::Modifier->value),
                TextInput::make('calories_visees')
                    ->label('Vos calories visées')
                    ->suffix('kcal')
                    ->helperText('Objectif souple, sous le budget : décalé du même écart, à ajuster à votre convenance.')
                    ->numeric()
                    ->integer()
                    ->minValue(ConseilObjectifs::KCAL_MIN)
                    ->maxValue(fn (Get $get): int => $get('decision') === DecisionBilan::Accepter->value ? (int) $this->budgetPropose : (int) $get('budget'))
                    ->required()
                    ->visible(fn (Get $get): bool => Goal::courant()?->calorie_target_kcal !== null
                        && in_array($get('decision'), [DecisionBilan::Accepter->value, DecisionBilan::Modifier->value], true))
                    ->validationMessages(['max' => 'Les calories visées ne peuvent pas dépasser le budget.']),
                Toggle::make('adopter_maintenance')
                    ->label(fn (): string => 'Retenir '.Nombre::entier((int) $this->bilan()?->maintenanceObservee).' kcal comme maintenance estimée')
                    ->helperText('Elle servira aux prochains budgets proposés dans « Objectifs », à la place de l\'estimation théorique. À n\'accepter que si vous notez tous vos repas.')
                    ->visible(fn (): bool => $this->bilan()?->maintenanceObservee !== null),
                Textarea::make('commentaire')
                    ->label('Vos conclusions')
                    ->placeholder('Facultatif. Ce qui a marché, ce que vous changez…')
                    ->rows(3)
                    ->maxLength(3000),
                DatePicker::make('prochain')
                    ->label('Prochain bilan')
                    ->minDate(CarbonImmutable::tomorrow())
                    ->maxDate(CarbonImmutable::today()->addDays(180))
                    ->required()
                    ->helperText('Proposé d\'après votre intervalle, décalé après une suspension.')
                    ->validationMessages(['after_or_equal' => 'Le prochain bilan doit être fixé au plus tôt demain.']),
            ]);
    }

    public function cloturer(): void
    {
        $bilan = $this->bilan();
        $objectif = Goal::courant();

        if ($bilan === null || $objectif === null || $this->dejaFait()) {
            Notification::make()->warning()->title('Bilan non enregistré')->body($objectif === null ? 'Fixez d\'abord un objectif.' : 'Le bilan du jour est déjà enregistré ; ajoutez au besoin une entrée dans le journal.')->persistent()->send();

            return;
        }

        $donnees = $this->form->getState();
        $decision = DecisionBilan::from($donnees['decision']);

        $review = ReviewRecorder::cloturer(
            $bilan,
            $objectif,
            $decision,
            match ($decision) {
                DecisionBilan::Accepter => $this->budgetPropose ?? $objectif->daily_calorie_budget,
                DecisionBilan::Modifier => (int) $donnees['budget'],
                DecisionBilan::Conserver => $objectif->daily_calorie_budget,
            },
            (bool) ($donnees['adopter_maintenance'] ?? false),
            $donnees['commentaire'] ?? null,
            CarbonImmutable::parse($donnees['prochain']),
            isset($donnees['calories_visees']) ? (int) $donnees['calories_visees'] : null,
        );

        Notification::make()
            ->success()
            ->title('Bilan enregistré')
            ->body('Il est consigné dans votre journal. Prochain bilan le '.$review->next_review_on->format('d/m/Y').'.')
            ->send();

        $this->redirect(JournalEntryResource::getUrl());
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('regler')
                ->label('Régler les rappels')
                ->icon(Heroicon::OutlinedCog6Tooth)
                ->color('gray')
                ->visible(fn (): bool => Goal::courant() !== null)
                ->fillForm(fn (): array => [
                    'review_interval_days' => TrackingSettings::courants()->review_interval_days,
                    'next_review_on' => ReviewSchedule::utilisateurCourant()->prochain()?->toDateString(),
                ])
                ->schema([
                    TextInput::make('review_interval_days')
                        ->label('Intervalle entre deux bilans')
                        ->suffix('jours')
                        ->numeric()
                        ->integer()
                        ->minValue(7)
                        ->maxValue(90)
                        ->required()
                        ->helperText('14 à 21 jours conseillés : plus court, la pente n\'est pas fiable.'),
                    DatePicker::make('next_review_on')
                        ->label('Prochain bilan')
                        ->required()
                        ->helperText('Une date tombant pendant une suspension, ou dans la semaine qui suit, est décalée.'),
                ])
                ->action(function (array $data): void {
                    TrackingSettings::courants()->fill($data)->save();
                    $prochain = ReviewSchedule::utilisateurCourant()->prochain();
                    Notification::make()->success()->title('Rappels réglés')->body('Prochain bilan le '.$prochain?->format('d/m/Y').'.')->send();
                }),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    protected function getViewData(): array
    {
        $bilan = $this->bilan();

        return [
            'bilan' => $bilan,
            'dernier' => $this->dejaFait() ? Review::dernier() : null,
            'prochain' => ReviewSchedule::utilisateurCourant()->prochain(),
            'theorique' => $this->maintenanceTheorique(),
            'comptes' => $bilan === null ? null : LoggingRegularity::deUtilisateur((int) Auth::id())->comptes($bilan->fin),
        ];
    }

    /**
     * @return array<string, string>
     */
    private function decisions(): array
    {
        $actuel = Nombre::entier((int) Goal::courant()?->daily_calorie_budget);
        $decisions = [
            DecisionBilan::Modifier->value => 'Choisir une autre valeur',
            DecisionBilan::Conserver->value => "Garder {$actuel} kcal",
        ];

        return $this->budgetPropose === null
            ? array_reverse($decisions, true)
            : [DecisionBilan::Accepter->value => 'Accepter '.Nombre::entier($this->budgetPropose)." kcal (actuel : {$actuel} kcal)", ...$decisions];
    }

    private function bilan(): ?PeriodicReview
    {
        return once(fn (): ?PeriodicReview => PeriodicReview::utilisateurCourant(TrackingSettings::courants()->review_interval_days, CarbonImmutable::today()));
    }

    private function dejaFait(): bool
    {
        return Review::dernier()?->reviewed_on->isSameDay(CarbonImmutable::today()) ?? false;
    }

    private function maintenanceTheorique(): ?int
    {
        $poids = WeightTrend::utilisateurCourant()->dernierPoids();

        try {
            return $poids === null ? null : CalorieBudget::calculer(Profile::query()->first(), $poids, 0)->maintenance;
        } catch (DonneesInsuffisantes) {
            return null;
        }
    }
}
