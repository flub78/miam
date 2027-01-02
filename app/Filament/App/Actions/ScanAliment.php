<?php

namespace App\Filament\App\Actions;

use App\Enums\OrigineAliment;
use App\Exceptions\ServiceIndisponible;
use App\Filament\App\Resources\ReferenceFoods\ReferenceFoodResource;
use App\Models\FoodBarcode;
use App\Models\ReferenceFood;
use App\Services\CodeProduit;
use App\Services\ListeAliments;
use App\Services\OpenFoodFacts;
use Closure;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Group;
use Filament\Schemas\Components\Text;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Laraskel\Scan\Filament\ScannerAction;
use Laraskel\Scan\FormatCode;

/**
 * Retrouve un aliment de la table de l'utilisateur en scannant son emballage (FR-87).
 *
 * Deux actions vont ensemble, au même endroit : {@see self::scanner()}, le bouton, et
 * {@see self::nouveau()}, ouverte par la première quand le code est inconnu, pour
 * l'associer à un aliment existant ou à un nouveau, pré-rempli par {@see OpenFoodFacts}.
 * Chacune remet l'aliment à sa fonction `$aliment`, qui reçoit `ReferenceFood $aliment`
 * et les paramètres habituels d'une action Filament.
 */
final class ScanAliment
{
    public const NOUVEAU = 'produitScanne';

    public static function scanner(Closure $aliment): Action
    {
        return ScannerAction::make()
            ->label('Scanner un produit')
            ->modalHeading('Scanner un produit')
            ->modalDescription('Visez le code-barres de l\'emballage.')
            // un code à 6 chiffres (UPC-E) n'existe pas en Europe et se confond avec d'autres
            ->formats([FormatCode::Ean13, FormatCode::Ean8, FormatCode::UpcA, FormatCode::Qr])
            ->action(function (array $data, Action $action, Page $livewire) use ($aliment): void {
                $code = CodeProduit::lire((string) $data['code']);

                if ($code === null) {
                    Notification::make()
                        ->danger()
                        ->title('Code non reconnu')
                        ->body('Ce n\'est pas un numéro de produit : il en faut un de 8, 12 ou 13 chiffres, sans erreur. Scannez à nouveau, ou recopiez les chiffres sous les barres.')
                        ->send();
                    $action->halt();
                }

                $connu = FoodBarcode::aliment($code);

                if ($connu !== null) {
                    $action->evaluate($aliment, ['aliment' => $connu]);

                    return;
                }

                // ouverte au même endroit que le bouton : en-tête de page ou formulaire
                $contexte = Arr::last($livewire->mountedActions)['context'] ?? [];
                $livewire->replaceMountedAction(self::NOUVEAU, ['code' => $code, ...self::proposition($code)], $contexte);
            });
    }

    public static function nouveau(Closure $aliment): Action
    {
        return Action::make(self::NOUVEAU)
            ->model(ReferenceFood::class)
            ->record(null)
            ->modalHeading('Nouveau produit')
            ->modalDescription(fn (array $arguments): string => 'Code '.($arguments['code'] ?? ''))
            ->modalSubmitActionLabel('Enregistrer dans ma table')
            ->modalAutofocus(false)
            ->fillForm(fn (array $arguments): array => $arguments['valeurs'] ?? [])
            ->schema(fn (Schema $schema, array $arguments): array => [
                Text::make((string) ($arguments['message'] ?? '')),
                Select::make('existant')
                    ->label('C\'est un aliment déjà dans ma table')
                    ->placeholder('Facultatif : tapez son nom')
                    ->helperText('Le code lui sera associé, ses valeurs ne changent pas.')
                    ->searchable()
                    ->getSearchResultsUsing(fn (string $search): array => ListeAliments::page([OrigineAliment::Personnelle], $search, parPage: 20)->pluck('label', 'id')->all())
                    ->getOptionLabelUsing(fn (mixed $value): ?string => ReferenceFood::query()->find((int) $value)?->label)
                    ->live(),
                Group::make(fn (): array => ReferenceFoodResource::champs())
                    ->columns(['default' => 1, 'md' => 2])
                    ->visible(fn (Get $get): bool => blank($get('existant'))),
            ])
            ->action(function (array $data, array $arguments, Action $action) use ($aliment): void {
                // les arguments passent par le navigateur : le code est relu
                $code = CodeProduit::lire((string) ($arguments['code'] ?? ''));

                if ($code === null) {
                    Notification::make()->danger()->title('Code perdu')->body('Scannez à nouveau le produit.')->send();

                    return;
                }

                $retenu = DB::transaction(function () use ($data, $code): ReferenceFood {
                    $entree = filled($data['existant'] ?? null)
                        ? ReferenceFood::query()->findOrFail((int) $data['existant'])
                        : ReferenceFood::create(Arr::except($data, ['existant']));
                    FoodBarcode::updateOrCreate(['code' => $code], ['reference_food_id' => $entree->id]);

                    return $entree;
                });

                Notification::make()->success()->title('Produit enregistré')->body(sprintf('« %s » sera retrouvé au prochain scan.', $retenu->label))->send();
                $action->evaluate($aliment, ['aliment' => $retenu]);
            });
    }

    /**
     * Valeurs proposées pour un code inconnu, et d'où elles viennent.
     *
     * @return array{message: string, valeurs: array<string, string|float|null>}
     */
    private static function proposition(string $code): array
    {
        $aLaMain = 'Recopiez les valeurs de l\'étiquette, ou choisissez un aliment de votre table.';

        try {
            $valeurs = OpenFoodFacts::chercher($code);
        } catch (ServiceIndisponible $exception) {
            return ['message' => $exception->getMessage().' '.$aLaMain, 'valeurs' => []];
        }

        return $valeurs === null
            ? ['message' => 'Produit inconnu d\''.OpenFoodFacts::MENTION.'. '.$aLaMain, 'valeurs' => []]
            : ['message' => 'Valeurs d\''.OpenFoodFacts::MENTION.', saisies par des bénévoles : comparez-les à l\'étiquette.', 'valeurs' => $valeurs];
    }
}
