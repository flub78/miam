<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Assistant (Lot 4)
    |--------------------------------------------------------------------------
    |
    | Volume du contexte transmis à l'assistant (FR-45) : nombre de pesées, de
    | repas et d'aliments de la table de référence, les plus récents (ou, pour la
    | table, les plus récemment modifiés). Plus de contexte = réponses mieux
    | informées, mais appels plus longs et plus coûteux.
    |
    | Le fournisseur et le modèle se règlent dans la brique laraskel-llm
    | (LARASKEL_LLM_FOURNISSEUR, LARASKEL_LLM_MODELE) ; sans eux, les réponses
    | sont simulées.
    |
    */

    'assistant' => [
        'pesees' => (int) env('MIAM_ASSISTANT_PESEES', 30),
        'repas' => (int) env('MIAM_ASSISTANT_REPAS', 30),
        'aliments' => (int) env('MIAM_ASSISTANT_ALIMENTS', 400),
    ],

];
