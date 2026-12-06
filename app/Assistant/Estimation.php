<?php

namespace App\Assistant;

/**
 * Résultat d'une estimation de repas par l'assistant, à proposer à
 * l'utilisateur avant enregistrement.
 */
final readonly class Estimation
{
    /**
     * @param  list<array{label: string, quantity: ?float, unit: string, kcal: int}>  $lignes  lignes du formulaire de repas
     * @param  ?string  $remarque  ce qui rend l'estimation incertaine, selon l'assistant
     * @param  string  $mention  mention de transparence de la brique LLM (réponse générée ou simulée)
     */
    public function __construct(
        public array $lignes,
        public int $kcalTotal,
        public ?string $remarque,
        public string $mention,
    ) {}
}
