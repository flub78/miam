<?php

namespace App\Filament\App\Forms;

use App\Services\Ciqual;
use App\Services\Nombre;
use Filament\Forms\Components\Select;

/**
 * Recherche d'un aliment dans la table officielle Ciqual (FR-71). La valeur du
 * champ est le code de l'aliment ; elle n'est pas enregistrée.
 */
final class ChoixCiqual
{
    public static function make(string $nom = 'ciqual'): Select
    {
        return Select::make($nom)
            ->label('Aliment de la table officielle')
            ->placeholder('Tapez un nom : pâtes cuites, comté…')
            ->searchable()
            ->getSearchResultsUsing(fn (string $search): array => collect(Ciqual::chercher($search))
                ->mapWithKeys(fn (array $aliment): array => [$aliment['code'] => self::libelle($aliment)])
                ->all())
            ->getOptionLabelUsing(function (mixed $value): ?string {
                $aliment = Ciqual::parCode((string) $value);

                return $aliment === null ? null : self::libelle($aliment);
            })
            ->noSearchResultsMessage('Aucun aliment trouvé : essayez un nom plus court ou plus général.')
            ->searchPrompt('Tapez un nom d\'aliment.')
            ->helperText('Valeurs pour 100 g. Source : '.Ciqual::MENTION.'.');
    }

    /**
     * @param  array{code: string, nom: string, kcal: float, proteines: float}  $aliment
     */
    private static function libelle(array $aliment): string
    {
        return sprintf('%s : %s kcal, %s g de protéines', $aliment['nom'], Nombre::entier($aliment['kcal']), str_replace('.', ',', (string) $aliment['proteines']));
    }
}
