<?php

namespace App\Filament\App\Forms;

use Filament\Actions\Action;
use Filament\Support\Icons\Heroicon;

/**
 * Bouton « Prendre une photo », à placer au-dessus d'un champ image : il ouvre
 * l'appareil photo du téléphone et dépose la photo dans le champ. Sur un champ
 * qui n'accepte que des images, le sélecteur d'Android ne propose que la galerie.
 *
 * Le comportement est dans `resources/js/filament/photo.js` ; le bouton n'est
 * affiché que sur un écran tactile (`.miam-prendre-photo`, thème Filament).
 */
final class BoutonPhoto
{
    public static function make(): Action
    {
        return Action::make('prendrePhoto')
            ->label('Prendre une photo')
            ->icon(Heroicon::OutlinedCamera)
            ->button()
            ->alpineClickHandler('window.miamPrendrePhoto($el)')
            ->extraAttributes(['class' => 'miam-prendre-photo']);
    }
}
