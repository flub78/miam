<?php

namespace App\Filament\App\Resources\ReferenceFoods\Actions;

use App\Assistant\PropositionNutriments;
use App\Enums\Nutriment;
use App\Filament\App\Resources\ReferenceFoods\Pages\ManageReferenceFoods;
use App\Models\ReferenceFood;
use App\Services\Nombre;
use App\Services\ReferenceFoodLearning;
use Closure;
use Filament\Actions\Action;
use Filament\Forms\Components\Hidden;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Support\Exceptions\Cancel;
use Filament\Support\Icons\Heroicon;
use Laraskel\Llm\EchecLlm;

/**
 * « Proposer les valeurs manquantes » (FR-82) : l'assistant propose les glucides,
 * lipides et fibres d'un lot d'aliments ; l'utilisateur corrige, coche ce qu'il
 * accepte, puis enregistre. Une valeur déjà connue n'est jamais remplacée.
 */
final class ProposerNutriments
{
    public static function make(): Action
    {
        return Action::make('proposerNutriments')
            ->label('Proposer les valeurs manquantes')
            ->icon(Heroicon::OutlinedSparkles)
            ->color('gray')
            ->modalHeading('Glucides, lipides et fibres proposés')
            ->modalDescription('Estimations de l\'assistant, à vérifier : corrigez-les au besoin et décochez ce que vous refusez. Rien n\'est enregistré avant votre accord, et une valeur que vous avez déjà n\'est pas remplacée.')
            ->modalSubmitActionLabel('Enregistrer les aliments cochés')
            ->schema([
                Repeater::make('propositions')
                    ->hiddenLabel()
                    ->addable(false)
                    ->deletable(false)
                    ->reorderable(false)
                    ->itemLabel(fn (array $state): string => (string) ($state['nom'] ?? ''))
                    ->truncateItemLabel(false)
                    ->columns(['default' => 2, 'md' => 4])
                    ->schema([
                        Hidden::make('cle'),
                        Hidden::make('nom'),
                        Hidden::make('proteines'),
                        Hidden::make('connues'),
                        Toggle::make('accepte')->label('Accepter')->inline(false),
                        ...array_map(self::champ(...), Nutriment::deduits()),
                    ]),
            ])
            ->mountUsing(fn (Schema $schema, ManageReferenceFoods $livewire) => self::demander($schema, $livewire))
            ->action(fn (array $data, ManageReferenceFoods $livewire) => self::enregistrer($data['propositions'] ?? [], $livewire));
    }

    private static function champ(Nutriment $nutriment): TextInput
    {
        return TextInput::make($nutriment->value)
            ->label($nutriment->libelle())
            ->suffix('g')
            ->numeric()
            ->minValue(0)
            ->maxValue(fn (Get $get): int => self::pour100((string) $get('cle')) ? ReferenceFoodLearning::PROTEINES_MAXIMUM_POUR_100 : ReferenceFoodLearning::PROTEINES_MAXIMUM_PAR_PORTION)
            ->step(0.1)
            ->readOnly(fn (Get $get): bool => self::connue($nutriment, $get))
            ->helperText(fn (Get $get): ?string => self::connue($nutriment, $get) ? 'Votre valeur, conservée.' : null)
            ->rules([
                fn (Get $get): Closure => function (string $attribute, mixed $value, Closure $fail) use ($get): void {
                    $total = (float) $get('proteines') + array_sum(array_map(fn (Nutriment $nutriment): float => (float) $get($nutriment->value), Nutriment::deduits()));

                    if ($get('accepte') && self::pour100((string) $get('cle')) && $total > ReferenceFoodLearning::NUTRIMENTS_MAXIMUM_POUR_100) {
                        $fail(sprintf('Avec les protéines, ces valeurs font %s g pour 100 g d\'aliment : c\'est impossible.', Nombre::decimal($total)));
                    }
                },
            ]);
    }

    /**
     * Interroge l'assistant à l'ouverture. Rien à compléter, ou assistant
     * indisponible : le message l'explique et la fenêtre ne s'ouvre pas.
     */
    private static function demander(Schema $schema, ManageReferenceFoods $livewire): void
    {
        $demandes = PropositionNutriments::manquantes($livewire->nutrimentsEcartes);

        if ($demandes === []) {
            Notification::make()->info()
                ->title('Rien à proposer')
                ->body($livewire->nutrimentsEcartes === []
                    ? 'Tous vos aliments ont leurs glucides, lipides et fibres.'
                    : 'Il ne reste que des valeurs que vous avez refusées, ou que l\'assistant ne sait pas donner. Rechargez la page pour les revoir, ou saisissez-les avec « Modifier ».')
                ->send();

            throw new Cancel;
        }

        try {
            $propositions = app(PropositionNutriments::class)->proposer($demandes);
        } catch (EchecLlm $echec) {
            Notification::make()->danger()
                ->title('Proposition impossible')
                ->body($echec->getMessage()."\nVous pouvez saisir ces valeurs vous-même avec « Modifier ».")
                ->persistent()
                ->send();

            throw new Cancel;
        }

        // sans valeur vraisemblable de l'assistant : passer aux suivants la prochaine fois
        $sansReponse = array_values(array_diff(array_column($demandes, 'cle'), array_column($propositions, 'cle')));
        $livewire->nutrimentsEcartes = [...$livewire->nutrimentsEcartes, ...$sansReponse];

        if ($sansReponse !== []) {
            Notification::make()->warning()
                ->title(sprintf('%d aliment(s) sans proposition', count($sansReponse)))
                ->body('L\'assistant n\'a pas donné de valeur, ou des valeurs incompatibles avec leurs calories : '.implode(', ', array_column(array_filter($demandes, fn (array $demande): bool => in_array($demande['cle'], $sansReponse, true)), 'nom')).'.')
                ->persistent()
                ->send();
        }

        $schema->fill(['propositions' => array_map(fn (array $proposition): array => [...$proposition, 'accepte' => true], $propositions)]);
    }

    /**
     * @param  array<array-key, array<string, mixed>>  $propositions
     */
    private static function enregistrer(array $propositions, ManageReferenceFoods $livewire): void
    {
        $completes = 0;
        $refuses = [];

        foreach ($propositions as $proposition) {
            $cle = (string) ($proposition['cle'] ?? '');

            if (! ($proposition['accepte'] ?? false)) {
                $refuses[] = $cle;

                continue;
            }

            // la portée du modèle limite la recherche aux aliments de l'utilisateur
            $aliment = ReferenceFood::query()->find((int) $cle);

            if ($aliment === null) {
                continue;
            }

            foreach (Nutriment::deduits() as $nutriment) {
                $colonne = self::pour100($cle) ? $nutriment->pour100() : $nutriment->parPortion();

                if ($aliment->getAttribute($colonne) === null && is_numeric($proposition[$nutriment->value] ?? null)) {
                    $aliment->setAttribute($colonne, $proposition[$nutriment->value]);
                }
            }

            if ($aliment->isDirty()) {
                $aliment->save();
                $completes++;
            }

            // une valeur laissée vide n'est pas redemandée aussitôt
            $refuses[] = $cle;
        }

        $livewire->nutrimentsEcartes = array_values(array_unique([...$livewire->nutrimentsEcartes, ...$refuses]));
        $reste = count(PropositionNutriments::manquantes($livewire->nutrimentsEcartes)) > 0;

        Notification::make()
            ->title($completes === 0 ? 'Aucun aliment modifié' : sprintf('%d valeur(s) d\'aliment enregistrée(s)', $completes))
            ->body($reste ? 'D\'autres aliments restent à compléter : relancez la proposition pour continuer.' : null)
            ->status($completes === 0 ? 'info' : 'success')
            ->send();
    }

    private static function connue(Nutriment $nutriment, Get $get): bool
    {
        return in_array($nutriment->value, (array) $get('connues'), true);
    }

    private static function pour100(string $cle): bool
    {
        return str_ends_with($cle, ':100');
    }
}
