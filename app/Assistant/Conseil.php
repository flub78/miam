<?php

namespace App\Assistant;

/**
 * Valeurs d'objectif conseillées par l'assistant, que l'utilisateur reprend,
 * modifie ou ignore ; rien n'est enregistré.
 */
final readonly class Conseil
{
    /**
     * @param  array{daily_calorie_budget: int, calorie_target_kcal: ?int, protein_target_g: ?int, protein_minimum_g: ?int, target_rate_kg_per_week?: float}  $valeurs  champs du formulaire d'objectif ; `null` : l'assistant ne conseille pas de fixer cette valeur ; rythme présent seulement s'il était demandé
     * @param  string  $explication  raisons données par l'assistant
     * @param  ?string  $avertissement  correction apportée par Miam aux valeurs reçues
     * @param  string  $mention  mention de transparence de la brique LLM
     */
    public function __construct(
        public array $valeurs,
        public string $explication,
        public ?string $avertissement,
        public string $mention,
    ) {}
}
