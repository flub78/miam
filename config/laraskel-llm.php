<?php

/*
| Réglages de la brique laraskel-llm propres à Miam. Les clés absentes gardent
| la valeur du package (vendor/flub78/laraskel-llm/config/laraskel-llm.php).
*/

return [

    /*
    |--------------------------------------------------------------------------
    | Tarifs (estimation des coûts)
    |--------------------------------------------------------------------------
    |
    | Prix en USD par million de jetons, par identifiant de modèle
    | (LARASKEL_LLM_MODELE). Un modèle absent apparaît « sans tarif » dans les
    | coûts de l'assistant : l'ajouter à chaque changement de modèle, ici ou à
    | l'écran (page Configuration), dont la table remplace alors celle-ci. Le
    | coût est figé à l'appel, un nouveau prix ne change pas les appels passés.
    |
    | Source : https://platform.claude.com/docs/en/about-claude/pricing
    | (relevé le 2026-12-30).
    |
    */

    'tarifs' => [
        'claude-sonnet-5-5' => ['entree' => 2.0, 'sortie' => 10.0],
        'claude-sonnet-5-6' => ['entree' => 2.0, 'sortie' => 10.0],
    ],

];
