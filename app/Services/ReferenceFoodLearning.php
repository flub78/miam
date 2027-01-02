<?php

namespace App\Services;

use App\Enums\Nutriment;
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
 * Les protéines (FR-70), glucides, lipides et fibres (FR-83) suivent les mêmes règles,
 * chacun à part, quand la ligne les donne. Ceux que le formulaire a proposés d'après un aliment au nom
 * approchant ({@see NutrientEstimator::proposer()}) ne sont pas une mesure : elles
 * ne complètent pas la table.
 *
 * Une cuillère (cc, cs) mesure moins bien qu'une balance : elle ne change jamais la
 * valeur pour 100 g d'un aliment connu, seulement sa valeur par portion, si celle-ci
 * est libre ou déjà exprimée en cuillères ({@see self::apprendreLaCuillere()}).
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
     * Somme maximale des nutriments pour 100 g : 100 g, plus les arrondis (jusqu'à
     * 102 g dans la table officielle).
     */
    public const NUTRIMENTS_MAXIMUM_POUR_100 = 102;

    /**
     * @param  ?list<int>  $lignesAApprendre  identifiants des lignes dont on apprend
     *                                        (lignes ajoutées ou modifiées) ; `null` : toutes
     * @param  ?array<value-of<Nutriment>, list<int>>  $nutrimentsAApprendre  de même, pour chaque nutriment
     * @return list<string> lignes écartées car invraisemblables, décrites pour l'utilisateur
     */
    public static function apprendre(Meal $repas, ?array $lignesAApprendre = null, ?array $nutrimentsAApprendre = null): array
    {
        $ecartees = [];
        $table = ReferenceFood::withoutGlobalScopes()
            ->where('user_id', $repas->user_id)
            ->get()
            ->keyBy('normalized_label');
        // la table telle qu'à la saisie, avant tout apprentissage
        $estimateurs = array_map(fn (Nutriment $nutriment): NutrientEstimator => new NutrientEstimator($table, $nutriment), Nutriment::cases());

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

            foreach ($entree !== null && $ligne->aUneQuantitePrecise() ? Nutriment::cases() : [] as $rang => $nutriment) {
                if ($ligne->getAttribute($nutriment->champ()) === null
                    || ($nutrimentsAApprendre !== null && ! in_array($ligne->id, $nutrimentsAApprendre[$nutriment->value] ?? [], true))
                    || self::proposeParApproximation($ligne, $nutriment, $estimateurs[$rang])) {
                    continue;
                }

                $invraisemblable = self::apprendreLeNutriment($ligne, $entree, $nutriment);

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
     * La valeur de la ligne est celle proposée d'après un autre aliment.
     */
    private static function proposeParApproximation(MealItem $ligne, Nutriment $nutriment, NutrientEstimator $estimateur): bool
    {
        $proposition = $estimateur->proposer($ligne->label, (string) $ligne->unit);

        return $proposition !== null && ! $proposition['exact']
            && MealItem::grammes($proposition['valeur'], (float) $ligne->quantity, (string) $ligne->unit) === (float) $ligne->getAttribute($nutriment->champ());
    }

    /**
     * Complète ou ajuste un nutriment de l'aliment. Sur une petite quantité,
     * l'arrondi au dixième fausse la valeur déduite : l'écart qu'il explique
     * n'ajuste rien.
     *
     * @return ?string description de la valeur si elle est invraisemblable, et alors écartée
     */
    private static function apprendreLeNutriment(MealItem $ligne, ReferenceFood $entree, Nutriment $nutriment): ?string
    {
        $pour100 = in_array($ligne->unit, MealItem::UNITES_POUR_100, true);
        $champ = $pour100 ? $nutriment->pour100() : $nutriment->parPortion();
        $maximum = self::maximum($ligne, self::PROTEINES_MAXIMUM_POUR_100, self::PROTEINES_MAXIMUM_PAR_PORTION);
        $facteur = ($pour100 ? 100 : 1) / (float) $ligne->quantity;
        $valeur = round((float) $ligne->getAttribute($nutriment->champ()) * $facteur, 1);

        if ($valeur > $maximum) {
            return sprintf('%s : %s g de %s %s (maximum %s)', trim($ligne->label), Nombre::entier($valeur), mb_strtolower($nutriment->libelle()), $pour100 ? 'pour 100 '.$ligne->unit : 'par '.$ligne->unit, Nombre::entier($maximum));
        }

        if (isset(MealItem::CUILLERES[(string) $ligne->unit])) {
            self::apprendreLaCuillere($ligne, $entree, $nutriment->value, $valeur);

            return null;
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
        $maximum = self::maximum($ligne, self::MAXIMUM_POUR_100, self::MAXIMUM_PAR_PORTION);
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
     * Maximum plausible dans l'unité de la ligne ; celui d'une cuillère se déduit
     * de son volume.
     */
    private static function maximum(MealItem $ligne, int $pour100, int $parPortion): int
    {
        $volume = MealItem::CUILLERES[(string) $ligne->unit] ?? null;

        return match (true) {
            in_array($ligne->unit, MealItem::UNITES_POUR_100, true) => $pour100,
            $volume !== null => intdiv($pour100 * $volume, 100),
            default => $parPortion,
        };
    }

    /**
     * Complète ou ajuste la valeur par cuillère d'un aliment connu. Rien ne change
     * si la table donne déjà cette valeur, à l'arrondi ou au seuil près, ni si la
     * portion de l'aliment est autre chose qu'une cuillère (« 1 pot »).
     *
     * @param  'kcal'|value-of<Nutriment>  $nature
     * @param  float  $observee  valeur observée par cuillère de la ligne
     */
    private static function apprendreLaCuillere(MealItem $ligne, ReferenceFood $entree, string $nature, float $observee): void
    {
        $unite = (string) $ligne->unit;
        $quantite = (float) $ligne->quantity;
        $connue = $entree->valeur($unite, $nature);

        if ($connue !== null) {
            $deduite = $nature === 'kcal'
                ? MealItem::calories($connue, $quantite, $unite) === $ligne->kcal
                : MealItem::grammes($connue, $quantite, $unite) === (float) $ligne->getAttribute(Nutriment::from($nature)->champ());

            if ($deduite || abs($observee - $connue) <= self::SEUIL_AJUSTEMENT * $connue) {
                return;
            }
        }

        $cuillere = $entree->cuillere();

        if ($cuillere === null && ($entree->unit_label !== null || $entree->kcal_per_unit !== null || array_any(Nutriment::cases(), fn (Nutriment $nutriment): bool => $entree->getAttribute($nutriment->parPortion()) !== null))) {
            return;
        }

        $champ = $nature.'_per_unit';
        $actuelle = $entree->getAttribute($champ);
        $valeur = $cuillere === null ? $observee : $observee * MealItem::CUILLERES[$cuillere] / MealItem::CUILLERES[$unite];

        $entree->update([
            $champ => round($actuelle === null ? $valeur : ((float) $actuelle + $valeur) / 2, 1),
            'unit_label' => $entree->unit_label ?? '1 '.$unite,
        ]);
    }

    /**
     * kcal pour 100 g / 100 ml, ou par cuillère, pièce ou portion, selon l'unité de la ligne.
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

        if (isset(MealItem::CUILLERES[(string) $ligne->unit])) {
            self::apprendreLaCuillere($ligne, $entree, 'kcal', $valeur);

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
