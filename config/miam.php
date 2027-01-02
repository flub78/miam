<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Assistant (Lot 4)
    |--------------------------------------------------------------------------
    |
    | Volume des données transmises à l'assistant (FR-45). Coaching : nombre de
    | dernières pesées et de derniers repas détaillés, en plus des synthèses
    | calculées par Miam, et nombre de messages précédents repris (chacun
    | tronqué à `longueur_message` caractères, le dernier à
    | `longueur_dernier_message`). Estimation d'une photo : nombre de noms
    | d'aliments de la table de référence, les plus récemment modifiés. Plus de
    | données = appels plus longs et plus coûteux.
    |
    | Le fournisseur et le modèle se règlent dans la brique laraskel-llm
    | (LARASKEL_LLM_FOURNISSEUR, LARASKEL_LLM_MODELE) ; sans eux, Miam refuse
    | les demandes à l'assistant avec un message explicite. Les photos jointes
    | à une question sont stockées sur `disque_photos` le temps de l'envoi.
    |
    */

    'assistant' => [
        'pesees' => (int) env('MIAM_ASSISTANT_PESEES', 7),
        'repas' => (int) env('MIAM_ASSISTANT_REPAS', 12),
        'aliments' => (int) env('MIAM_ASSISTANT_ALIMENTS', 400),
        'echanges' => (int) env('MIAM_ASSISTANT_ECHANGES', 6),
        'longueur_message' => (int) env('MIAM_ASSISTANT_LONGUEUR_MESSAGE', 1000),
        'longueur_dernier_message' => (int) env('MIAM_ASSISTANT_LONGUEUR_DERNIER_MESSAGE', 4000),
        'disque_photos' => env('MIAM_ASSISTANT_DISQUE_PHOTOS', 'local'),
    ],

    /*
    |--------------------------------------------------------------------------
    | Produits du commerce (FR-87)
    |--------------------------------------------------------------------------
    |
    | Base interrogée quand un code-barres scanné est inconnu. Seul le numéro du
    | produit est envoyé. `agent` est le nom sous lequel Miam se présente : Open
    | Food Facts souhaite « Application/version (contact) » ; par défaut, aucun
    | contact n'est donné.
    |
    */

    'produits' => [
        'adresse' => env('MIAM_PRODUITS_ADRESSE', 'https://world.openfoodfacts.org'),
        'agent' => env('MIAM_PRODUITS_AGENT', 'ApplicationWeb/1.0'),
        'delai_secondes' => (int) env('MIAM_PRODUITS_DELAI', 8),
    ],

];
