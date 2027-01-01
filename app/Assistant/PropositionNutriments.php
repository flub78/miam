<?php

namespace App\Assistant;

use App\Enums\Nutriment;
use App\Models\ReferenceFood;
use App\Services\Ciqual;
use App\Services\ReferenceFoodLearning;
use Illuminate\Database\Eloquent\Builder;
use Laraskel\Llm\Assistant;
use Laraskel\Llm\EchecLlm;
use Prism\Prism\Schema\ArraySchema;
use Prism\Prism\Schema\NumberSchema;
use Prism\Prism\Schema\ObjectSchema;

/**
 * Cas d'usage « proposer les glucides, lipides et fibres manquants » de la table de
 * l'utilisateur connecté (FR-82), par lots. L'assistant propose, l'utilisateur
 * accepte ou corrige : rien n'est enregistré ici.
 *
 * Une valeur est demandée par base de l'aliment : pour 100 g, par portion, ou les deux.
 *
 * @phpstan-type Demande array{cle: string, id: int, pour100: bool, nom: string, base: string, kcal: float, proteines: ?float, connues: array<string, float>, officiel: ?string}
 * @phpstan-type Proposition array{cle: string, nom: string, proteines: ?float, connues: list<string>, carb: ?float, fat: ?float, fiber: ?float}
 */
final class PropositionNutriments
{
    public const CAS_USAGE = 'proposition-nutriments';

    /**
     * Valeurs demandées à la fois : ce qui se relit d'une traite.
     */
    public const LOT = 15;

    public const JETONS_MAX = 4000;

    /**
     * Énergie des nutriments admise au-delà des calories connues : en part, plus
     * quelques kcal pour les aliments très légers. En dessous, rien n'est exigé :
     * l'alcool, par exemple, n'est pas un nutriment suivi.
     */
    private const ENERGIE_ADMISE = 1.3;

    private const ENERGIE_ADMISE_KCAL = 15;

    public function __construct(private readonly Assistant $assistant) {}

    /**
     * Prochaines valeurs manquantes, les aliments les plus mangés d'abord.
     *
     * @param  list<string>  $ecartees  clés à ne pas reproposer
     * @return list<Demande>
     */
    public static function manquantes(array $ecartees = []): array
    {
        $demandes = [];
        $aliments = ReferenceFood::query()
            ->where(fn (Builder $requete): Builder => $requete->whereNotNull('kcal_per_100')->orWhereNotNull('kcal_per_unit'))
            ->withCount('mealItems')
            ->orderByDesc('meal_items_count')
            ->orderBy('label')
            ->get();

        foreach ($aliments as $aliment) {
            foreach ([true, false] as $pour100) {
                $demande = self::demande($aliment, $pour100);

                if ($demande !== null && ! in_array($demande['cle'], $ecartees, true)) {
                    $demandes[] = $demande;
                }

                if (count($demandes) === self::LOT) {
                    return $demandes;
                }
            }
        }

        return $demandes;
    }

    /**
     * @param  non-empty-list<Demande>  $demandes
     * @return list<Proposition> une par demande à laquelle l'assistant a répondu de façon vraisemblable
     *
     * @throws EchecLlm assistant indisponible ou réponse inexploitable (message prêt à afficher)
     */
    public function proposer(array $demandes): array
    {
        ModeleBranche::verifier($this->assistant);

        $reponse = $this->assistant->pour(self::CAS_USAGE)
            ->systeme('dieteticien')
            ->gabarit('proposition-nutriments', ['demandes' => $demandes])
            ->structure(self::schema())
            ->jetonsMax(self::JETONS_MAX)
            ->executer();

        return self::depuisDonnees($reponse->donnees ?? [], $demandes);
    }

    public static function schema(): ObjectSchema
    {
        return new ObjectSchema(
            name: 'proposition_nutriments',
            description: 'Glucides, lipides et fibres d\'aliments',
            properties: [
                new ArraySchema('aliments', 'Un élément par aliment demandé', new ObjectSchema(
                    name: 'aliment',
                    description: 'Valeurs d\'un aliment, pour la quantité indiquée dans la demande',
                    properties: [
                        new NumberSchema('numero', 'Numéro de l\'aliment dans la demande'),
                        new NumberSchema('glucides', 'Glucides en grammes, fibres non comprises ; null si tu ne sais pas', nullable: true),
                        new NumberSchema('lipides', 'Lipides en grammes ; null si tu ne sais pas', nullable: true),
                        new NumberSchema('fibres', 'Fibres en grammes ; null si tu ne sais pas', nullable: true),
                    ],
                    requiredFields: ['numero', 'glucides', 'lipides', 'fibres'],
                )),
            ],
            requiredFields: ['aliments'],
        );
    }

    /**
     * Garde les valeurs déjà connues et écarte celles qui sont impossibles ou incohérentes avec les calories connues.
     *
     * @param  array<string, mixed>  $donnees
     * @param  list<Demande>  $demandes
     * @return list<Proposition>
     *
     * @throws EchecLlm aucune valeur exploitable
     */
    public static function depuisDonnees(array $donnees, array $demandes): array
    {
        $propositions = [];

        foreach (is_array($donnees['aliments'] ?? null) ? $donnees['aliments'] : [] as $aliment) {
            $numero = is_array($aliment) && is_numeric($aliment['numero'] ?? null) ? (int) $aliment['numero'] : 0;
            $demande = $demandes[$numero - 1] ?? null;

            if (! is_array($aliment) || $demande === null) {
                continue;
            }

            $valeur = fn (Nutriment $nutriment): ?float => is_numeric($aliment[$nutriment->cleOfficielle()] ?? null) ? round((float) $aliment[$nutriment->cleOfficielle()], 1) : null;
            $valeurs = ['carb' => $valeur(Nutriment::Glucides), 'fat' => $valeur(Nutriment::Lipides), 'fiber' => $valeur(Nutriment::Fibres)];

            $nouvelles = array_filter(array_diff_key($valeurs, $demande['connues']), is_float(...));
            $valeurs = [
                'carb' => $demande['connues']['carb'] ?? $valeurs['carb'],
                'fat' => $demande['connues']['fat'] ?? $valeurs['fat'],
                'fiber' => $demande['connues']['fiber'] ?? $valeurs['fiber'],
            ];

            if ($nouvelles !== [] && self::vraisemblable($valeurs, $demande)) {
                $propositions[$demande['cle']] = [
                    'cle' => $demande['cle'],
                    'nom' => $demande['nom'].' ('.$demande['base'].')',
                    'proteines' => $demande['proteines'],
                    'connues' => array_keys($demande['connues']),
                    ...$valeurs,
                ];
            }
        }

        if ($propositions === []) {
            throw new EchecLlm('L\'assistant n\'a donné aucune valeur exploitable : réessayez.');
        }

        return array_values($propositions);
    }

    /**
     * @param  array{carb: ?float, fat: ?float, fiber: ?float}  $valeurs
     * @param  Demande  $demande
     */
    private static function vraisemblable(array $valeurs, array $demande): bool
    {
        $energie = 0.0;
        $total = 0.0;

        foreach ([Nutriment::Proteines->value => $demande['proteines'], ...$valeurs] as $nutriment => $grammes) {
            if ($grammes < 0) {
                return false;
            }

            $energie += (float) $grammes * Nutriment::from($nutriment)->kcalParGramme();
            $total += (float) $grammes;
        }

        return $energie <= self::ENERGIE_ADMISE * $demande['kcal'] + self::ENERGIE_ADMISE_KCAL
            && (! $demande['pour100'] || $total <= ReferenceFoodLearning::NUTRIMENTS_MAXIMUM_POUR_100);
    }

    /**
     * @return ?Demande `null` si l'aliment n'a pas cette base, ou que rien n'y manque
     */
    private static function demande(ReferenceFood $aliment, bool $pour100): ?array
    {
        $colonne = fn (Nutriment $nutriment): string => $pour100 ? $nutriment->pour100() : $nutriment->parPortion();
        $kcal = $pour100 ? $aliment->kcal_per_100 : $aliment->kcal_per_unit;

        if ($kcal === null || array_all(Nutriment::deduits(), fn (Nutriment $nutriment): bool => $aliment->getAttribute($colonne($nutriment)) !== null)) {
            return null;
        }

        $proteines = $aliment->getAttribute($colonne(Nutriment::Proteines));
        $connues = [];

        foreach (Nutriment::deduits() as $nutriment) {
            $valeur = $aliment->getAttribute($colonne($nutriment));

            if ($valeur !== null) {
                $connues[$nutriment->value] = (float) $valeur;
            }
        }

        $proche = $pour100 ? Ciqual::plusProche($aliment->label) : null;

        return [
            'cle' => $aliment->id.($pour100 ? ':100' : ':portion'),
            'id' => $aliment->id,
            'pour100' => $pour100,
            'nom' => $aliment->label,
            'base' => $pour100 ? 'pour 100 g' : ($aliment->unit_label ?? '1 portion'),
            'kcal' => (float) $kcal,
            'proteines' => $proteines === null ? null : (float) $proteines,
            'connues' => $connues,
            'officiel' => $proche === null ? null : sprintf(
                '%s : %s kcal, glucides %s g, lipides %s g, fibres %s g',
                $proche['nom'], $proche['kcal'], $proche['glucides'] ?? '?', $proche['lipides'] ?? '?', $proche['fibres'] ?? '?',
            ),
        ];
    }
}
