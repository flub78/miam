<?php

namespace App\Assistant;

use App\Filament\App\Resources\Meals\Schemas\MealForm;
use App\Models\MealItem;
use App\Models\User;
use Laraskel\Llm\Assistant;
use Laraskel\Llm\EchecLlm;
use Prism\Prism\Schema\ArraySchema;
use Prism\Prism\Schema\EnumSchema;
use Prism\Prism\Schema\NumberSchema;
use Prism\Prism\Schema\ObjectSchema;
use Prism\Prism\Schema\StringSchema;

/**
 * Cas d'usage « estimer un repas » (FR-15, FR-16) : une description et/ou une
 * photo → les aliments identifiés, avec quantité, unité et calories, prêts à
 * remplir les lignes du formulaire de repas, que l'utilisateur corrige avant
 * d'enregistrer.
 *
 * La table de référence de l'utilisateur est transmise au modèle et, pour un
 * aliment qu'elle connaît, ses calories sont recalculées à partir d'elle
 * (FR-25) : la valeur établie par l'utilisateur prime sur l'estimation.
 */
final class EstimationRepas
{
    public const CAS_USAGE = 'estimation-repas';

    public function __construct(private readonly Assistant $assistant) {}

    /**
     * Sans modèle branché (fournisseur « simulation »), l'estimation est refusée
     * plutôt que de proposer des aliments fictifs.
     *
     * @throws EchecLlm assistant indisponible ou réponse inexploitable (message prêt à afficher)
     */
    public function estimer(User $utilisateur, ?string $description, ?string $cheminPhoto): Estimation
    {
        $description = filled($description) ? trim((string) $description) : null;

        if ($description === null && $cheminPhoto === null) {
            throw new EchecLlm('Décrivez le repas ou ajoutez une photo pour que l\'assistant l\'estime.');
        }

        // une réponse simulée remplirait le repas d'aliments fictifs : mieux vaut le dire
        if ($this->assistant->estSimule()) {
            throw new EchecLlm('L\'assistant n\'est pas configuré sur ce serveur (aucun modèle de langage branché) : l\'administrateur doit renseigner LARASKEL_LLM_FOURNISSEUR, LARASKEL_LLM_MODELE et la clé d\'API du fournisseur.');
        }

        $requete = $this->assistant->pour(self::CAS_USAGE)
            ->systeme('dieteticien')
            ->gabarit('estimation-repas', [
                'description' => $description,
                'avecImage' => $cheminPhoto !== null,
                'tableReference' => AssistantContext::depuisConfiguration()->tableReference($utilisateur),
            ])
            ->structure(self::schema());

        if ($cheminPhoto !== null) {
            $requete->image($cheminPhoto);
        }

        $reponse = $requete->executer();

        return self::depuisDonnees($reponse->donnees ?? [], $reponse->mentionTransparence());
    }

    /**
     * Format de réponse demandé au modèle.
     */
    public static function schema(): ObjectSchema
    {
        return new ObjectSchema(
            name: 'estimation_repas',
            description: 'Estimation calorique d\'un repas, aliment par aliment',
            properties: [
                new ArraySchema('aliments', 'Aliments identifiés', new ObjectSchema(
                    name: 'aliment',
                    description: 'Un aliment du repas',
                    properties: [
                        new StringSchema('libelle', 'Nom court de l\'aliment, en français'),
                        new NumberSchema('quantite', 'Quantité estimée, dans l\'unité indiquée', minimum: 0),
                        new EnumSchema('unite', 'Unité de la quantité', array_keys(MealItem::UNITES)),
                        new NumberSchema('kcal', 'Kilocalories pour cette quantité', minimum: 0),
                    ],
                    requiredFields: ['libelle', 'quantite', 'unite', 'kcal'],
                )),
                new NumberSchema('kcal_total', 'Total des kilocalories du repas', minimum: 0),
                new StringSchema('remarque', 'Ce qui rend l\'estimation incertaine, en une phrase ; vide sinon'),
            ],
            requiredFields: ['aliments', 'kcal_total', 'remarque'],
        );
    }

    /**
     * Traduit la réponse du modèle en lignes de repas. Une ligne sans libellé
     * est ignorée ; une unité inconnue devient « portion » ; une quantité nulle
     * est omise. Les calories d'un aliment de la table de référence sont
     * recalculées à partir d'elle (utilisateur connecté). Le total est la
     * somme des lignes, ou le total annoncé s'il n'y en a aucune.
     *
     * @param  array<string, mixed>  $donnees
     *
     * @throws EchecLlm réponse sans aliment ni total exploitable
     */
    public static function depuisDonnees(array $donnees, string $mention): Estimation
    {
        $lignes = [];

        foreach (is_array($donnees['aliments'] ?? null) ? $donnees['aliments'] : [] as $aliment) {
            if (! is_array($aliment) || ! is_string($aliment['libelle'] ?? null) || trim($aliment['libelle']) === '') {
                continue;
            }

            $libelle = mb_substr(trim($aliment['libelle']), 0, 150);
            $unite = is_string($aliment['unite'] ?? null) && array_key_exists($aliment['unite'], MealItem::UNITES) ? $aliment['unite'] : 'portion';
            $quantite = is_numeric($aliment['quantite'] ?? null) && (float) $aliment['quantite'] > 0 ? round((float) $aliment['quantite'], 1) : null;
            $kcal = is_numeric($aliment['kcal'] ?? null) ? max(0, (int) round((float) $aliment['kcal'])) : 0;

            if ($quantite !== null) {
                $kcal = MealForm::caloriesDeReference($libelle, $quantite, $unite) ?? $kcal;
            }

            $lignes[] = ['label' => $libelle, 'quantity' => $quantite, 'unit' => $unite, 'kcal' => $kcal];
        }

        $totalAnnonce = is_numeric($donnees['kcal_total'] ?? null) ? max(0, (int) round((float) $donnees['kcal_total'])) : null;

        if ($lignes === [] && $totalAnnonce === null) {
            throw new EchecLlm('L\'assistant n\'a reconnu aucun aliment : précisez la description ou reprenez la photo, ou saisissez le repas à la main.');
        }

        $remarque = is_string($donnees['remarque'] ?? null) && trim($donnees['remarque']) !== '' ? trim($donnees['remarque']) : null;

        return new Estimation(
            lignes: $lignes,
            kcalTotal: $lignes === [] ? (int) $totalAnnonce : array_sum(array_column($lignes, 'kcal')),
            remarque: $remarque,
            mention: $mention,
        );
    }
}
