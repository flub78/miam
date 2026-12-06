<?php

namespace App\Services;

/**
 * Garde des photos privées (FR-5) : un chemin de photo venu d'un formulaire
 * n'est accepté que s'il se trouve dans le dossier de l'utilisateur. Utilisée
 * par `preventFilePathTampering()` des champs de fichier, et en dernier rempart
 * avant tout envoi, rattachement ou effacement. Le
 * navigateur peut substituer n'importe quel chemin texte à l'état d'un champ
 * de fichier ; sans ce contrôle, la photo d'un autre utilisateur serait
 * rattachée à un repas, envoyée à l'assistant ou effacée.
 */
final class PhotoPrivee
{
    /**
     * Vrai si le chemin relatif est rangé sous le dossier donné, sans remontée.
     */
    public static function estDans(string $chemin, string $dossier): bool
    {
        return str_starts_with($chemin, rtrim($dossier, '/').'/')
            && ! str_contains($chemin, '..')
            && ! str_contains($chemin, '\\');
    }
}
