<?php

use App\Providers\Filament\AppPanelProvider;

return [

    /*
    |--------------------------------------------------------------------------
    | Accueil
    |--------------------------------------------------------------------------
    |
    | Page d'arrivée de l'application, où mènent la connexion et le bouton
    | « Accueil ». `/dashboard` est l'accueil fourni par la brique ; avec une autre
    | adresse, il n'est pas monté.
    |
    */

    // Miam : l'accueil est le panneau des utilisateurs (AppPanelProvider) ; celui de la brique
    // ne sert qu'à la page « Mon profil »
    'accueil' => env('LARASKEL_PANEL_ACCUEIL', '/app'),

    /*
    |--------------------------------------------------------------------------
    | Marque de l'application
    |--------------------------------------------------------------------------
    |
    | - logo     : chemin d'asset (`asset()`) ; `null` : nom de l'application en texte.
    | - favicon  : chemin d'asset ; `null` : `favicon.ico` de l'application.
    | - avec_nom : `true` pour afficher le nom à côté du logo ; `false` (défaut) :
    |              le logo seul.
    |
    */

    'marque' => [
        'logo' => env('LARASKEL_PANEL_LOGO', 'images/logo-miam.svg'),
        // Miam : assez grande pour l'écran d'accueil d'un téléphone ; iOS prend /apple-touch-icon.png
        'favicon' => env('LARASKEL_PANEL_FAVICON', '/images/icones/miam-192.png'),
        'avec_nom' => (bool) env('LARASKEL_PANEL_AVEC_NOM', true),
    ],

    /*
    |--------------------------------------------------------------------------
    | Panneau de l'application
    |--------------------------------------------------------------------------
    |
    | Accueil et pages métier, monté à la racine, sans préfixe d'adresse.
    |
    | - brand_logo / dark_brand_logo : chemins d'assets ; `null` : `marque.logo`,
    |                sinon le nom de l'application.
    | - primary_color : couleur primaire (hexadécimal) ; `null` : celle du panneau
    |                d'administration.
    | - vite_theme : point d'entrée Vite d'un thème Filament ; `null` : celui du
    |                panneau d'administration.
    |
    */

    'application' => [
        'brand_logo' => null,
        'dark_brand_logo' => null,
        'primary_color' => null,
        'vite_theme' => null,
    ],

    /*
    |--------------------------------------------------------------------------
    | Panneau d'administration
    |--------------------------------------------------------------------------
    |
    | Un bouton y mène depuis chaque autre panneau Filament, pour qui y a accès.
    |
    | - default : ce panneau est-il le panneau Filament par défaut de l'application.
    |             Mettre `false` dans une application qui déclare son propre
    |             panneau métier comme panneau par défaut.
    | - path       : préfixe d'URL du panneau.
    | - brand_name : nom affiché dans l'en-tête du panneau.
    | - brand_logo / dark_brand_logo / favicon : chemins d'assets (`asset()`),
    |                laissés à `null` pour utiliser le rendu texte par défaut.
    | - primary_color : couleur primaire (hexadécimal). Dans Miam, le thème
    |                (`vite_theme`) la remplace par celle de resources/css/charte.css.
    | - marker_color : couleur de la barre du haut des pages d'administration,
    |                assez foncée pour un texte blanc ; `null` : barre neutre,
    |                sans le nom « Administration ».
    | - vite_theme : point d'entrée Vite d'un thème Filament de l'application
    |                (ex. `resources/css/filament/theme.css`, créé par
    |                `php artisan make:filament-theme`) ; `null` (défaut) : thème
    |                Filament standard.
    |
    */

    'administration' => [
        'default' => env('LARASKEL_PANEL_ADMIN_DEFAULT', false),
        'path' => env('LARASKEL_PANEL_ADMIN_PATH', 'admin'),
        'brand_name' => env('LARASKEL_PANEL_ADMIN_BRAND_NAME', 'Miam... — administration'),
        'brand_logo' => 'images/logo-miam.svg',
        'dark_brand_logo' => null,
        'favicon' => null,
        'primary_color' => '#0369a1',
        'marker_color' => env('LARASKEL_PANEL_ADMIN_MARKER_COLOR', '#c2410c'),
        'vite_theme' => AppPanelProvider::THEME,
    ],

];
