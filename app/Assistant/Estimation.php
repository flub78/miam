<?php

namespace App\Assistant;

/**
 * Résultat d'une estimation de repas par l'assistant, à proposer à
 * l'utilisateur avant enregistrement.
 */
final readonly class Estimation
{
    /**
     * @param  list<array{label: string, quantity: ?float, unit: string, kcal: ?int, kcal_reference: ?float, protein_g: ?float, protein_reference: ?float, carb_g: ?float, carb_reference: ?float, fat_g: ?float, fat_reference: ?float, fiber_g: ?float, fiber_reference: ?float, photo: ?int}>  $lignes  lignes du formulaire de repas ; `kcal` est `null` quand ni la table de référence ni l'assistant ne permettent de les calculer ; `kcal_reference` : valeur pour 100 g / 100 ml, ou par pièce ou portion ; de même pour les nutriments, en grammes ; `photo` : rang de la photo dans le repas (à partir de 0) où l'aliment a été vu, `null` s'il vient de la description
     * @param  ?string  $remarque  ce qui rend l'estimation incertaine, selon l'assistant
     * @param  string  $mention  mention de transparence de la brique LLM (réponse générée ou simulée)
     * @param  list<array{libelle: string, nom: string, proteines_seules: bool}>  $officiels  aliments du repas dont les valeurs, ou les seules protéines, viennent de la table Ciqual, avec leur nom dans cette table
     */
    public function __construct(
        public array $lignes,
        public int $kcalTotal,
        public ?string $remarque,
        public string $mention,
        public array $officiels = [],
    ) {}

    /**
     * Aliments dont l'utilisateur doit saisir les calories.
     *
     * @return list<string>
     */
    public function alimentsACompleter(): array
    {
        return array_column(array_filter($this->lignes, fn (array $ligne): bool => $ligne['kcal'] === null), 'label');
    }
}
