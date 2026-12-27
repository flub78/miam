<?php

namespace App\Services;

use App\Models\Meal;
use App\Models\MealItem;
use App\Models\ReferenceFood;

/**
 * Apprentissage de la table de référence à l'enregistrement d'un repas.
 *
 * Pour chaque ligne à quantité précise (FR-23, {@see MealItem::aUneQuantitePrecise()}),
 * la valeur unitaire observée (kcal pour 100 g / 100 ml, ou kcal par pièce ou
 * portion) est comparée à la table de l'utilisateur :
 * - aliment absent : il est ajouté, sans confirmation ;
 * - aliment présent sans valeur de ce type : la valeur est complétée ;
 * - écart supérieur à {@see self::SEUIL_AJUSTEMENT} : la valeur est ajustée à la
 *   moyenne de l'ancienne et de la nouvelle, jamais dupliquée (FR-24) ;
 * - écart inférieur : la table ne change pas ;
 * - valeur invraisemblable (au-delà de {@see self::MAXIMUM_POUR_100} ou de
 *   {@see self::MAXIMUM_PAR_PORTION}, le plus souvent une faute de frappe sur la
 *   quantité) : rien n'est appris, et la ligne est renvoyée pour être signalée.
 *
 * Les protéines (FR-70) suivent les mêmes règles, à part des calories, quand la
 * ligne les donne. Celles que le formulaire a proposées d'après un aliment au nom
 * approchant ({@see ProteinEstimator::proposer()}) ne sont pas une mesure : elles
 * ne complètent pas la table.
 *
 * Toute ligne dont le libellé est connu est rattachée à son entrée, qu'elle
 * soit apprise ou non.
 */
final class ReferenceFoodLearning
{
    /**
     * Écart relatif au-delà duquel une valeur connue est ajustée (± 15 %).
     */
    public const SEUIL_AJUSTEMENT = 0.15;

    /**
     * Densité maximale plausible, en kcal pour 100 g / 100 ml : celle des graisses pures.
     */
    public const MAXIMUM_POUR_100 = 900;

    /**
     * Valeur maximale plausible d'une pièce ou d'une portion, en kcal.
     */
    public const MAXIMUM_PAR_PORTION = 9000;

    /**
     * Protéines maximales plausibles, en grammes : pour 100 g / 100 ml, et par
     * pièce ou portion.
     */
    public const PROTEINES_MAXIMUM_POUR_100 = 100;

    public const PROTEINES_MAXIMUM_PAR_PORTION = 500;

    /**
     * @param  ?list<int>  $lignesAApprendre  identifiants des lignes dont on apprend
     *                                        (lignes ajoutées ou modifiées) ; `null` : toutes
     * @param  ?list<int>  $proteinesAApprendre  de même, pour les protéines
     * @return list<string> lignes écartées car invraisemblables, décrites pour l'utilisateur
     */
    public static function apprendre(Meal $repas, ?array $lignesAApprendre = null, ?array $proteinesAApprendre = null): array
    {
        $ecartees = [];
        $table = ReferenceFood::withoutGlobalScopes()
            ->where('user_id', $repas->user_id)
            ->get()
            ->keyBy('normalized_label');
        $estimateur = new ProteinEstimator($table); // la table telle qu'à la saisie, avant tout apprentissage

        foreach ($repas->items()->get() as $ligne) {
            $cle = ReferenceFood::normaliser($ligne->label);
            $entree = $table->get($cle);

            if ($ligne->aUneQuantitePrecise() && ($lignesAApprendre === null || in_array($ligne->id, $lignesAApprendre, true))) {
                $invraisemblable = self::invraisemblable($ligne);

                if ($invraisemblable !== null) {
                    $ecartees[] = $invraisemblable;
                } else {
                    $entree = self::enregistrer($repas, $ligne, $entree);
                    $table->put($cle, $entree);
                }
            }

            if ($entree !== null && $ligne->protein_g !== null && $ligne->aUneQuantitePrecise() && ($proteinesAApprendre === null || in_array($ligne->id, $proteinesAApprendre, true)) && ! self::proposeesParApproximation($ligne, $estimateur)) {
                $invraisemblable = self::apprendreLesProteines($ligne, $entree);

                if ($invraisemblable !== null) {
                    $ecartees[] = $invraisemblable;
                }
            }

            if ($entree !== null && $ligne->reference_food_id !== $entree->id) {
                $ligne->update(['reference_food_id' => $entree->id]);
            }
        }

        return $ecartees;
    }

    /**
     * Les protéines de la ligne sont celles proposées d'après un autre aliment.
     */
    private static function proposeesParApproximation(MealItem $ligne, ProteinEstimator $estimateur): bool
    {
        $proposition = $estimateur->proposer($ligne->label, (string) $ligne->unit);

        return $proposition !== null && ! $proposition['exact']
            && MealItem::proteines($proposition['valeur'], (float) $ligne->quantity, (string) $ligne->unit) === (float) $ligne->protein_g;
    }

    /**
     * Complète ou ajuste les protéines de l'aliment. Sur une petite quantité,
     * l'arrondi au dixième fausse la valeur déduite : l'écart qu'il explique
     * n'ajuste rien.
     *
     * @return ?string description de la valeur si elle est invraisemblable, et alors écartée
     */
    private static function apprendreLesProteines(MealItem $ligne, ReferenceFood $entree): ?string
    {
        $pour100 = in_array($ligne->unit, MealItem::UNITES_POUR_100, true);
        $champ = $pour100 ? 'protein_per_100' : 'protein_per_unit';
        $maximum = $pour100 ? self::PROTEINES_MAXIMUM_POUR_100 : self::PROTEINES_MAXIMUM_PAR_PORTION;
        $facteur = ($pour100 ? 100 : 1) / (float) $ligne->quantity;
        $valeur = round((float) $ligne->protein_g * $facteur, 1);

        if ($valeur > $maximum) {
            return sprintf('%s : %s g de protéines %s (maximum %s)', trim($ligne->label), Nombre::entier($valeur), $pour100 ? 'pour 100 '.$ligne->unit : 'par '.$ligne->unit, Nombre::entier($maximum));
        }

        $actuelle = $entree->getAttribute($champ);

        if ($actuelle === null) {
            $entree->update([$champ => $valeur]);
        } elseif (abs($valeur - (float) $actuelle) > max(self::SEUIL_AJUSTEMENT * (float) $actuelle, 0.1 + 0.05 * $facteur)) {
            $entree->update([$champ => round(((float) $actuelle + $valeur) / 2, 1)]);
        }

        return null;
    }

    /**
     * Description de la valeur observée si elle dépasse le maximum plausible,
     * `null` sinon.
     */
    private static function invraisemblable(MealItem $ligne): ?string
    {
        $pour100 = in_array($ligne->unit, MealItem::UNITES_POUR_100, true);
        $maximum = $pour100 ? self::MAXIMUM_POUR_100 : self::MAXIMUM_PAR_PORTION;
        $valeur = self::valeurObservee($ligne);

        if ($valeur <= $maximum) {
            return null;
        }

        return sprintf(
            '%s : %s kcal %s (maximum %s)',
            trim($ligne->label),
            Nombre::entier($valeur),
            $pour100 ? 'pour 100 '.$ligne->unit : 'par '.$ligne->unit,
            Nombre::entier($maximum),
        );
    }

    /**
     * kcal pour 100 g / 100 ml, ou par pièce ou portion, selon l'unité de la ligne.
     */
    private static function valeurObservee(MealItem $ligne): float
    {
        $pour100 = in_array($ligne->unit, MealItem::UNITES_POUR_100, true);

        return round($ligne->kcal / (float) $ligne->quantity * ($pour100 ? 100 : 1), 1);
    }

    private static function enregistrer(Meal $repas, MealItem $ligne, ?ReferenceFood $entree): ReferenceFood
    {
        $pour100 = in_array($ligne->unit, MealItem::UNITES_POUR_100, true);
        $champ = $pour100 ? 'kcal_per_100' : 'kcal_per_unit';
        $valeur = self::valeurObservee($ligne);

        if ($entree === null) {
            $entree = new ReferenceFood([
                'label' => trim($ligne->label),
                $champ => $valeur,
                'unit_label' => $pour100 ? null : '1 '.$ligne->unit,
            ]);
            $entree->user_id = $repas->user_id;
            $entree->save();

            return $entree;
        }

        $actuelle = $entree->getAttribute($champ);

        if ($actuelle === null || (float) $actuelle <= 0) {
            $entree->update([$champ => $valeur] + ($pour100 || $entree->unit_label !== null ? [] : ['unit_label' => '1 '.$ligne->unit]));
        } elseif (abs($valeur - (float) $actuelle) / (float) $actuelle > self::SEUIL_AJUSTEMENT) {
            $entree->update([$champ => round(((float) $actuelle + $valeur) / 2, 1)]);
        }

        return $entree;
    }
}
