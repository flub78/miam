<?php

namespace App\Assistant;

use App\Models\User;
use App\Services\CalorieBudget;
use App\Services\DetailBudget;
use App\Services\Nombre;
use Laraskel\Llm\Assistant;
use Laraskel\Llm\EchecLlm;
use Prism\Prism\Schema\NumberSchema;
use Prism\Prism\Schema\ObjectSchema;
use Prism\Prism\Schema\StringSchema;

/**
 * Cas d'usage « conseiller les objectifs » (FR-69) : à partir du suivi de
 * l'utilisateur, du poids cible et du rythme qu'il a saisis (l'assistant propose
 * ce dernier s'il est vide), il conseille le budget, les calories visées et les protéines, et les justifie.
 * L'utilisateur décide : Miam ne porte aucune valeur d'objectif par défaut.
 */
final class ConseilObjectifs
{
    public const CAS_USAGE = 'conseil-objectifs';

    /**
     * Plafond de jetons de la réponse : le défaut de la brique (1 024) a déjà coupé des réponses réelles.
     */
    public const JETONS_MAX = 4000;

    /**
     * Bornes de saisie, au-delà desquelles une valeur est une erreur.
     */
    public const KCAL_MIN = 800;

    public const KCAL_MAX = 6000;

    public const PROTEINES_MIN = 10;

    public const PROTEINES_MAX = 400;

    /**
     * Perte la plus rapide admise sans suivi médical, en kg par semaine.
     */
    public const RYTHME_MAX = 1.5;

    public function __construct(private readonly Assistant $assistant) {}

    /**
     * @param  ?float  $rythme  kg par semaine ; `null` pour que l'assistant en propose un
     * @param  ?DetailBudget  $calcul  budget calculé par Miam pour ce rythme (maintien s'il est `null`), `null` si le profil est incomplet
     *
     * @throws EchecLlm assistant indisponible ou réponse inexploitable (message prêt à afficher)
     */
    public function conseiller(User $utilisateur, float $poidsCible, ?float $rythme, ?DetailBudget $calcul): Conseil
    {
        ModeleBranche::verifier($this->assistant);

        $plancher = CalorieBudget::plancher($utilisateur->profile()->withoutGlobalScope('utilisateur_courant')->first()?->sex);

        $reponse = $this->assistant->pour(self::CAS_USAGE)
            ->systeme('dieteticien', ['contexte' => AssistantContext::depuisConfiguration()->pourObjectifs($utilisateur)])
            ->gabarit('conseil-objectifs', [
                'poidsCible' => $poidsCible,
                'rythme' => $rythme,
                'calcul' => $calcul,
                'plancher' => $plancher,
                'rythmeMax' => self::RYTHME_MAX,
            ])
            ->structure(self::schema())
            ->jetonsMax(self::JETONS_MAX)
            ->executer();

        return self::depuisDonnees($reponse->donnees ?? [], $plancher, $reponse->mentionTransparence(), $rythme === null);
    }

    /**
     * Format de réponse demandé au modèle.
     */
    public static function schema(): ObjectSchema
    {
        return new ObjectSchema(
            name: 'conseil_objectifs',
            description: 'Objectifs quotidiens conseillés',
            properties: [
                new NumberSchema('budget_kcal', 'Budget quotidien : plafond à ne pas dépasser, en kcal'),
                new NumberSchema('calories_visees_kcal', 'Objectif souple, au plus égal au budget, en kcal ; null si un second niveau n\'apporte rien', nullable: true),
                new NumberSchema('proteines_visees_g', 'Protéines visées par jour, en g ; null si aucune cible n\'est justifiée', nullable: true),
                new NumberSchema('proteines_minimum_g', 'Minimum de protéines par jour, en moyenne sur une semaine, au plus égal aux protéines visées, en g ; null si inutile', nullable: true),
                new NumberSchema('rythme_kg_par_semaine', 'Rythme de perte conseillé, en kg par semaine, seulement s\'il est demandé ; null sinon', nullable: true),
                new StringSchema('explication', 'Raisons de ces valeurs, en trois à cinq phrases'),
            ],
            requiredFields: ['budget_kcal', 'calories_visees_kcal', 'proteines_visees_g', 'proteines_minimum_g', 'rythme_kg_par_semaine', 'explication'],
        );
    }

    /**
     * Contrôle la réponse : valeurs dans les bornes de saisie et cohérentes
     * entre elles ; des calories sous le minimum conseillé sans suivi médical y
     * sont ramenées, ce que l'avertissement signale.
     *
     * @param  array<string, mixed>  $donnees
     * @param  bool  $avecRythme  le rythme était demandé à l'assistant ; sinon, celui de l'utilisateur reste
     *
     * @throws EchecLlm valeurs absentes ou incohérentes
     */
    public static function depuisDonnees(array $donnees, int $plancher, string $mention, bool $avecRythme = false): Conseil
    {
        $rythme = $donnees['rythme_kg_par_semaine'] ?? null;

        $budget = self::entier($donnees['budget_kcal'] ?? null, self::KCAL_MIN, self::KCAL_MAX);
        $visees = self::entier($donnees['calories_visees_kcal'] ?? null, self::KCAL_MIN, self::KCAL_MAX);
        $cible = self::entier($donnees['proteines_visees_g'] ?? null, self::PROTEINES_MIN, self::PROTEINES_MAX);
        $minimum = self::entier($donnees['proteines_minimum_g'] ?? null, self::PROTEINES_MIN, self::PROTEINES_MAX);

        if ($budget === null || ($visees !== null && $visees > $budget) || ($cible !== null && $minimum !== null && $minimum > $cible)) {
            throw new EchecLlm('L\'assistant a donné des valeurs incohérentes, qui ont été écartées : redemandez-lui conseil.');
        }

        if ($avecRythme && (! is_numeric($rythme) || $rythme < 0 || $rythme > self::RYTHME_MAX)) {
            throw new EchecLlm('L\'assistant n\'a pas proposé de rythme utilisable : indiquez le vôtre, ou redemandez-lui conseil.');
        }

        $releve = min($budget, $visees ?? $budget) < $plancher;

        return new Conseil(
            valeurs: [
                'daily_calorie_budget' => max($budget, $plancher),
                'calorie_target_kcal' => $visees === null ? null : max($visees, $plancher),
                'protein_target_g' => $cible,
                'protein_minimum_g' => $minimum,
                ...($avecRythme ? ['target_rate_kg_per_week' => round((float) $rythme, 2)] : []),
            ],
            explication: is_string($donnees['explication'] ?? null) ? trim($donnees['explication']) : '',
            avertissement: $releve ? 'Miam a relevé les calories conseillées à '.Nombre::entier($plancher).' kcal, minimum conseillé sans suivi médical.' : null,
            mention: $mention,
        );
    }

    /**
     * @throws EchecLlm valeur hors des bornes
     */
    private static function entier(mixed $valeur, int $min, int $max): ?int
    {
        if (! is_numeric($valeur)) {
            return null;
        }

        $entier = (int) round((float) $valeur);

        if ($entier < $min || $entier > $max) {
            throw new EchecLlm("L'assistant a conseillé une valeur invraisemblable ({$entier}, admis : de {$min} à {$max}) : redemandez-lui conseil.");
        }

        return $entier;
    }
}
