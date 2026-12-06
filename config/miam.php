<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Assistant (Lot 4)
    |--------------------------------------------------------------------------
    |
    | Volume du contexte transmis à l'assistant (FR-45) : nombre de pesées, de
    | repas et d'aliments de la table de référence, les plus récents (ou, pour la
    | table, les plus récemment modifiés), et nombre de messages précédents de
    | la conversation repris à chaque question de coaching (chacun tronqué à
    | `longueur_message` caractères). Plus de contexte =
    | réponses mieux informées, mais appels plus longs et plus coûteux.
    |
    | Le fournisseur et le modèle se règlent dans la brique laraskel-llm
    | (LARASKEL_LLM_FOURNISSEUR, LARASKEL_LLM_MODELE) ; sans eux, Miam refuse
    | les demandes à l'assistant avec un message explicite. Les photos jointes
    | à une question sont stockées sur `disque_photos` le temps de l'envoi.
    |
    */

    'assistant' => [
        'pesees' => (int) env('MIAM_ASSISTANT_PESEES', 30),
        'repas' => (int) env('MIAM_ASSISTANT_REPAS', 30),
        'aliments' => (int) env('MIAM_ASSISTANT_ALIMENTS', 400),
        'echanges' => (int) env('MIAM_ASSISTANT_ECHANGES', 10),
        'longueur_message' => (int) env('MIAM_ASSISTANT_LONGUEUR_MESSAGE', 4000),
        'disque_photos' => env('MIAM_ASSISTANT_DISQUE_PHOTOS', 'local'),
    ],

];
