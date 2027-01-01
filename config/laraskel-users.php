<?php

use Laravel\Fortify\Features;

return [

    /*
    |--------------------------------------------------------------------------
    | Écrans d'authentification et de profil
    |--------------------------------------------------------------------------
    |
    | Les vues `laraskel-users::auth.*` et `laraskel-users::profile.show` sont
    | autoportantes (feuille de style intégrée). Une application avec sa propre
    | charte publie les vues (`php artisan vendor:publish
    | --tag=laraskel-users-views`) et les restyle.
    |
    | - theme      : valeur de l'attribut `data-theme` posé sur `<html>` (thème
    |                daisyUI par exemple). `null` : aucun attribut.
    |
    */

    /*
    |--------------------------------------------------------------------------
    | Fonctionnalités Fortify
    |--------------------------------------------------------------------------
    |
    | Appliquées à `fortify.features` par la brique **uniquement si
    | l'application n'a pas publié `config/fortify.php`** (sinon le choix de
    | l'application prime). La brique fixe alors aussi `fortify.limiters.login`
    | (5 tentatives par minute) et `fortify.lowercase_usernames`.
    |
    | Fonctionnalités prises en charge par la brique (vues fournies) :
    | - Features::registration()             : inscription libre (`/register`).
    |                                          À retirer si seul l'administrateur
    |                                          crée les comptes.
    | - Features::resetPasswords()           : mot de passe oublié / lien de
    |                                          définition envoyé par l'administrateur.
    | - Features::emailVerification()        : vérification de l'adresse e-mail.
    | - Features::updateProfileInformation() : modification du profil.
    | - Features::updatePasswords()          : changement de mot de passe.
    |
    | Non prises en charge (ni vues ni migrations dans la brique) :
    | Features::twoFactorAuthentication(), Features::passkeys().
    |
    */

    'fortify' => [
        'features' => [
            // miam : pas d'inscription libre, les comptes sont créés par
            // l'administrateur (PRD FR-1).
            Features::resetPasswords(),
            Features::emailVerification(),
            Features::updateProfileInformation(),
            Features::updatePasswords(),
        ],
    ],

    'theme' => env('LARASKEL_USERS_THEME'),

    // Miam : charte appliquée par resources/css/laraskel-users.css
    // (couleurs, polices et arrondis tirés de resources/css/charte.css).
    'stylesheets' => ['resources/css/laraskel-users.css'],

];
