<?php

namespace App\Assistant;

use App\Models\MealItem;
use App\Models\ReferenceFood;
use App\Models\User;
use App\Services\Ciqual;
use Laraskel\Llm\Assistant;
use Laraskel\Llm\EchecLlm;
use Prism\Prism\Schema\ArraySchema;
use Prism\Prism\Schema\EnumSchema;
use Prism\Prism\Schema\NumberSchema;
use Prism\Prism\Schema\ObjectSchema;
use Prism\Prism\Schema\StringSchema;
use RuntimeException;

/**
 * Cas d'usage « estimer un repas » (FR-15, FR-16) : une description et/ou des
 * photos (une par plat, par exemple) → les aliments identifiés, avec quantité et unité, prêts à
 * remplir les lignes du formulaire de repas, que l'utilisateur corrige avant
 * d'enregistrer.
 *
 * Le modèle identifie, Miam calcule. Un aliment de la table de référence, dont
 * seuls les noms sont transmis, prend la valeur établie par l'utilisateur
 * (FR-25) ; pour un autre, le modèle estime une valeur pour 100 g / 100 ml, ou
 * par cuillère, pièce ou portion. Miam en déduit les calories des lignes et le total. Il en
 * va de même des protéines (FR-70), que le modèle estime pour chaque aliment
 * puisque la table ne les a pas toujours.
 *
 * Pour un aliment en g ou ml absent de la table, l'estimation sert d'abord à
 * retrouver sa valeur officielle dans {@see Ciqual} (FR-71) : elle n'est gardée
 * qu'en cas de doute, ou si cette table est illisible.
 */
final class EstimationRepas
{
    public const CAS_USAGE = 'estimation-repas';

    /**
     * Plafond de jetons de la réponse : le défaut de la brique (1 024) couperait
     * la liste des aliments de plusieurs plats.
     */
    public const JETONS_MAX = 4000;

    public function __construct(private readonly Assistant $assistant) {}

    /**
     * Sans modèle branché (fournisseur « simulation »), l'estimation est refusée
     * plutôt que de proposer des aliments fictifs.
     *
     * @param  array<int, string>  $photos  chemins absolus des photos à analyser, sous leur rang dans le repas (à partir de 0)
     * @param  list<string>  $dejaComptes  aliments déjà dans le repas, que l'assistant ne doit pas redonner ; il peut alors n'avoir rien à ajouter
     *
     * @throws EchecLlm assistant indisponible ou réponse inexploitable (message prêt à afficher)
     */
    public function estimer(User $utilisateur, ?string $description, array $photos = [], array $dejaComptes = []): Estimation
    {
        $description = filled($description) ? trim((string) $description) : null;

        if ($description === null && $photos === []) {
            throw new EchecLlm('Décrivez le repas ou ajoutez une photo pour que l\'assistant l\'estime.');
        }

        // une réponse simulée remplirait le repas d'aliments fictifs : mieux vaut le dire
        ModeleBranche::verifier($this->assistant);

        $requete = $this->assistant->pour(self::CAS_USAGE)
            ->systeme('dieteticien')
            ->gabarit('estimation-repas', [
                'description' => $description,
                'numeros' => array_map(fn (int $rang): int => $rang + 1, array_keys($photos)),
                'dejaComptes' => $dejaComptes,
                // une photo peut montrer n'importe quel aliment connu ; un texte permet de les présélectionner
                'alimentsConnus' => AssistantContext::depuisConfiguration()->alimentsConnus($utilisateur, $photos === [] ? $description : null),
            ])
            ->structure(self::schema())
            ->jetonsMax(self::JETONS_MAX);

        foreach ($photos as $photo) {
            $requete->image($photo);
        }

        $reponse = $requete->executer();

        return self::depuisDonnees($reponse->donnees ?? [], $reponse->mentionTransparence(), array_keys($photos), $description !== null, $dejaComptes !== []);
    }

    /**
     * Format de réponse demandé au modèle.
     */
    public static function schema(): ObjectSchema
    {
        return new ObjectSchema(
            name: 'estimation_repas',
            description: 'Aliments et quantités d\'un repas',
            properties: [
                new ArraySchema('aliments', 'Aliments identifiés', new ObjectSchema(
                    name: 'aliment',
                    description: 'Un aliment du repas',
                    properties: [
                        new StringSchema('libelle', 'Nom court de l\'aliment, en français'),
                        new NumberSchema('quantite', 'Quantité estimée, dans l\'unité indiquée'),
                        new EnumSchema('unite', 'Unité de la quantité', array_keys(MealItem::UNITES)),
                        new NumberSchema('kcal_reference', 'Aliment absent de la liste des aliments connus : kilocalories pour 100 g ou 100 ml, ou par cuillère, pièce ou portion, selon l\'unité ; null pour un aliment connu', nullable: true),
                        new NumberSchema('proteines_reference', 'Protéines en grammes, pour 100 g ou 100 ml, ou par cuillère, pièce ou portion, selon l\'unité ; toujours renseignées'),
                        new NumberSchema('photo', 'Numéro de la photo où l\'aliment est visible, tel que donné dans la demande ; null s\'il ne vient que de la description', nullable: true),
                    ],
                    requiredFields: ['libelle', 'quantite', 'unite', 'kcal_reference', 'proteines_reference', 'photo'],
                )),
                new StringSchema('remarque', 'Ce qui rend l\'estimation incertaine, en une phrase ; vide sinon'),
            ],
            requiredFields: ['aliments', 'remarque'],
        );
    }

    /**
     * Traduit la réponse du modèle en lignes de repas ({@see self::ligne()}) ;
     * une ligne sans libellé est ignorée. Le total est la somme des lignes.
     *
     * @param  array<string, mixed>  $donnees
     * @param  list<int>  $rangs  rangs dans le repas des photos transmises
     * @param  bool  $avecDescription  une description accompagnait les photos : un aliment sans numéro de photo en vient
     * @param  bool  $videAdmis  ne rien reconnaître est une réponse valable (repas déjà en partie détaillé)
     *
     * @throws EchecLlm réponse sans aliment exploitable
     */
    public static function depuisDonnees(array $donnees, string $mention, array $rangs = [], bool $avecDescription = true, bool $videAdmis = false): Estimation
    {
        $lignes = [];
        $officiels = [];

        foreach (is_array($donnees['aliments'] ?? null) ? $donnees['aliments'] : [] as $aliment) {
            $traduit = is_array($aliment) ? self::ligne($aliment) : null;

            if ($traduit === null) {
                continue;
            }

            $photo = is_numeric($aliment['photo'] ?? null) ? (int) $aliment['photo'] - 1 : null;
            $lignes[] = [...$traduit['ligne'], 'photo' => match (true) {
                in_array($photo, $rangs, true) => $photo,
                // une seule photo : un aliment qui n'est pas de la description ne peut venir que d'elle
                count($rangs) === 1 && ($photo !== null || ! $avecDescription) => $rangs[0],
                default => null,
            }];

            if ($traduit['officiel'] !== null) {
                $officiels[] = $traduit['officiel'];
            }
        }

        if ($lignes === [] && ! $videAdmis) {
            throw new EchecLlm('L\'assistant n\'a reconnu aucun aliment : précisez la description ou reprenez la photo, ou saisissez le repas à la main.');
        }

        $remarque = is_string($donnees['remarque'] ?? null) && trim($donnees['remarque']) !== '' ? trim($donnees['remarque']) : null;

        return new Estimation(
            lignes: $lignes,
            kcalTotal: (int) array_sum(array_column($lignes, 'kcal')),
            remarque: $remarque,
            mention: $mention,
            officiels: $officiels,
        );
    }

    /**
     * Traduit un aliment donné par le modèle en ligne de repas, `null` sans
     * libellé. Une unité inconnue devient « portion » ; une quantité nulle
     * (une fois arrondie au dixième) ou négative est omise. Les calories sont
     * calculées à partir de la table de référence (utilisateur connecté), à
     * défaut de la table officielle Ciqual, à défaut de la valeur estimée par le
     * modèle ; sans aucune des trois, ou sans quantité, elles restent à saisir
     * plutôt que d'être comptées pour zéro. Des protéines inconnues le restent.
     *
     * @param  array<mixed>  $aliment  `libelle`, `quantite`, `unite`, `kcal_reference`, `proteines_reference`
     * @param  bool  $valeurImposee  les valeurs données, fournies par l'utilisateur, priment sur les tables
     * @return ?array{ligne: array{label: string, quantity: ?float, unit: string, kcal: ?int, kcal_reference: ?float, protein_g: ?float, protein_reference: ?float}, officiel: ?array{libelle: string, nom: string, proteines_seules: bool}}
     */
    public static function ligne(array $aliment, bool $valeurImposee = false): ?array
    {
        if (! is_string($aliment['libelle'] ?? null) || trim($aliment['libelle']) === '') {
            return null;
        }

        $libelle = mb_substr(trim($aliment['libelle']), 0, 150);
        $unite = is_string($aliment['unite'] ?? null) && array_key_exists($aliment['unite'], MealItem::UNITES) ? $aliment['unite'] : 'portion';
        $quantite = is_numeric($aliment['quantite'] ?? null) ? round((float) $aliment['quantite'], 1) : 0.0;
        $quantite = $quantite > 0 ? $quantite : null;
        $estimee = self::valeurDonnee($aliment['kcal_reference'] ?? null);
        $proteinesEstimees = self::valeurDonnee($aliment['proteines_reference'] ?? null);
        $connue = $valeurImposee && $estimee !== null ? $estimee : ReferenceFood::valeurPour($libelle, $unite);
        $proteinesConnues = $valeurImposee && $proteinesEstimees !== null ? $proteinesEstimees : ReferenceFood::proteinesPour($libelle, $unite);
        $kcal = $connue ?? $estimee;
        $officiel = $kcal !== null && in_array($unite, MealItem::UNITES_POUR_100, true) ? self::officiel($libelle, $kcal, $proteinesConnues ?? $proteinesEstimees) : null;
        $reference = $connue ?? $officiel['kcal'] ?? $estimee;
        $proteines = $proteinesConnues ?? $officiel['proteines'] ?? $proteinesEstimees;

        return [
            'ligne' => [
                'label' => $libelle,
                'quantity' => $quantite,
                'unit' => $unite,
                'kcal' => $quantite === null || $reference === null ? null : MealItem::calories($reference, $quantite, $unite),
                'kcal_reference' => $reference,
                'protein_g' => $quantite === null || $proteines === null ? null : MealItem::proteines($proteines, $quantite, $unite),
                'protein_reference' => $proteines,
            ],
            'officiel' => $officiel !== null && ($connue === null || $proteinesConnues === null)
                ? ['libelle' => $libelle, 'nom' => $officiel['nom'], 'proteines_seules' => $connue !== null]
                : null,
        ];
    }

    /**
     * Valeur de référence donnée par le modèle, `null` si absente ou négative.
     */
    public static function valeurDonnee(mixed $valeur): ?float
    {
        return is_numeric($valeur) && $valeur >= 0 ? (float) $valeur : null;
    }

    /**
     * Une table officielle illisible est signalée dans le journal, sans faire
     * perdre l'estimation déjà obtenue du modèle.
     *
     * @return ?array{code: string, nom: string, kcal: float, proteines: float}
     */
    private static function officiel(string $libelle, float $kcal, ?float $proteines): ?array
    {
        try {
            return Ciqual::correspondance($libelle, $kcal, $proteines);
        } catch (RuntimeException $erreur) {
            report($erreur);

            return null;
        }
    }
}
