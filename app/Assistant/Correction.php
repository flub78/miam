<?php

namespace App\Assistant;

/**
 * Réponse de l'assistant dans la discussion sur un repas, avec les lignes du
 * repas une fois ses modifications appliquées.
 */
final readonly class Correction
{
    /**
     * @param  array<string, array<string, mixed>>  $lignes  lignes du formulaire de repas, sous leur clé d'origine ; une ligne ajoutée porte dans `photo` le rang de sa photo dans le repas (à partir de 0), ou `null`
     * @param  list<string>  $changements  ce que Miam a changé, une phrase par ligne ; vide si rien n'a changé
     * @param  list<string>  $aCompleter  aliments ajoutés ou modifiés dont les calories restent à saisir
     * @param  string  $mention  mention de transparence de la brique LLM
     */
    public function __construct(
        public string $reponse,
        public array $lignes,
        public array $changements,
        public array $aCompleter,
        public string $mention,
    ) {}
}
