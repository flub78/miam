<?php

namespace App\Assistant;

/**
 * Résultat d'une proposition de menu, déjà enregistrée dans le menu de la semaine.
 */
final readonly class MenuPropose
{
    /**
     * @param  list<string>  $avertissements  écarts constatés par Miam avec la demande (budget d'un jour, repas libre), prêts à afficher
     * @param  string  $mention  mention de transparence de la brique LLM
     */
    public function __construct(
        public array $avertissements,
        public string $mention,
    ) {}
}
