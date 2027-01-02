<?php

namespace App\Assistant;

use App\Enums\Nutriment;
use App\Models\MealItem;
use App\Models\ReferenceFood;
use App\Models\User;
use App\Services\Ciqual;
use App\Services\Nombre;
use App\Services\NutrimentsDuRepas;
use Illuminate\Support\Str;
use Laraskel\Llm\Assistant;
use Laraskel\Llm\EchecLlm;
use Prism\Prism\Schema\ArraySchema;
use Prism\Prism\Schema\BooleanSchema;
use Prism\Prism\Schema\EnumSchema;
use Prism\Prism\Schema\NumberSchema;
use Prism\Prism\Schema\ObjectSchema;
use Prism\Prism\Schema\StringSchema;

/**
 * Cas d'usage « discuter d'un repas » (FR-74) : l'utilisateur conteste ou
 * précise un aliment, une quantité ou une valeur ; l'assistant, qui voit les
 * lignes du repas et ses photos, répond et demande des modifications.
 *
 * Le modèle désigne les lignes à ajouter, modifier ou retirer, Miam les applique
 * et recalcule : une ligne qu'il ne cite pas ne peut pas changer. Une valeur
 * donnée par l'utilisateur dans la discussion prime sur les tables ; toute autre
 * suit les règles de {@see EstimationRepas::ligne()}.
 */
final class CorrectionRepas
{
    public const CAS_USAGE = 'correction-repas';

    public const JETONS_MAX = 4000;

    public const LONGUEUR_MAX = 2000;

    public function __construct(private readonly Assistant $assistant) {}

    /**
     * @param  array<string, array<string, mixed>>  $lignes  lignes du formulaire de repas, par clé
     * @param  array<int, string>  $photos  chemins absolus des photos du repas, sous leur rang (à partir de 0)
     * @param  list<array{role: string, texte: string}>  $historique  messages précédents, du plus ancien au plus récent
     *
     * @throws EchecLlm assistant indisponible ou réponse inexploitable (message prêt à afficher)
     */
    public function corriger(User $utilisateur, array $lignes, ?string $description, array $photos, array $historique, string $message): Correction
    {
        $message = trim($message);

        if ($message === '') {
            throw new EchecLlm('Écrivez votre message à l\'assistant.');
        }

        if (mb_strlen($message) > self::LONGUEUR_MAX) {
            throw new EchecLlm(sprintf('Message trop long : %d caractères au plus.', self::LONGUEUR_MAX));
        }

        ModeleBranche::verifier($this->assistant);

        $requete = $this->assistant->pour(self::CAS_USAGE)
            ->systeme('dieteticien')
            ->gabarit('correction-repas', [
                'lignes' => array_map(self::decrirePourLeModele(...), array_values($lignes)),
                'description' => filled($description) ? trim((string) $description) : null,
                'numeros' => array_map(fn (int $rang): int => $rang + 1, array_keys($photos)),
                'historique' => Coaching::historiqueBorne($historique),
                'message' => $message,
                'alimentsConnus' => AssistantContext::depuisConfiguration()->alimentsConnus($utilisateur, implode(' ', [$message, ...array_column($lignes, 'label')])),
            ])
            ->structure(self::schema())
            ->jetonsMax(self::JETONS_MAX);

        foreach ($photos as $photo) {
            $requete->image($photo);
        }

        $reponse = $requete->executer();

        return self::appliquer($lignes, $reponse->donnees ?? [], $reponse->mentionTransparence(), array_keys($photos));
    }

    public static function schema(): ObjectSchema
    {
        return new ObjectSchema(
            name: 'correction_repas',
            description: 'Réponse à l\'utilisateur et modifications des aliments du repas',
            properties: [
                new StringSchema('reponse', 'Réponse à l\'utilisateur, en français, en quelques phrases'),
                new ArraySchema('modifications', 'Modifications à appliquer ; liste vide si rien ne change', new ObjectSchema(
                    name: 'modification',
                    description: 'Une modification du repas',
                    properties: [
                        new EnumSchema('action', 'Nature de la modification', ['ajouter', 'modifier', 'retirer']),
                        new NumberSchema('ligne', 'Numéro de la ligne à modifier ou à retirer ; null pour un ajout', nullable: true),
                        new StringSchema('libelle', 'Nom de l\'aliment ; null s\'il ne change pas', nullable: true),
                        new NumberSchema('quantite', 'Quantité, dans l\'unité indiquée ; null si elle ne change pas', nullable: true),
                        // pas d'EnumSchema : Anthropic refuse une énumération qui admet null (erreur 400)
                        new StringSchema('unite', 'Unité de la quantité, parmi : '.implode(', ', array_keys(MealItem::UNITES)).' ; null si elle ne change pas', nullable: true),
                        new NumberSchema('kcal_reference', 'Kilocalories pour 100 g ou 100 ml, ou par cuillère, pièce ou portion, selon l\'unité ; null si elles ne changent pas', nullable: true),
                        new NumberSchema('proteines_reference', 'Protéines en grammes, pour la même référence ; null si elles ne changent pas', nullable: true),
                        new NumberSchema('glucides_reference', 'Glucides en grammes, fibres non comprises, pour la même référence ; null s\'ils ne changent pas', nullable: true),
                        new NumberSchema('lipides_reference', 'Lipides en grammes, pour la même référence ; null s\'ils ne changent pas', nullable: true),
                        new NumberSchema('fibres_reference', 'Fibres en grammes, pour la même référence ; null si elles ne changent pas', nullable: true),
                        new BooleanSchema('valeur_de_l_utilisateur', 'Vrai si l\'utilisateur a lui-même donné ou contesté les calories, les protéines, les glucides, les lipides ou les fibres'),
                        new NumberSchema('photo', 'Pour un ajout, numéro de la photo où l\'aliment est visible ; null sinon', nullable: true),
                    ],
                    requiredFields: ['action', 'ligne', 'libelle', 'quantite', 'unite', 'kcal_reference', 'proteines_reference', 'glucides_reference', 'lipides_reference', 'fibres_reference', 'valeur_de_l_utilisateur', 'photo'],
                )),
            ],
            requiredFields: ['reponse', 'modifications'],
        );
    }

    /**
     * Applique au repas les modifications demandées par le modèle. Les numéros
     * de ligne désignent les lignes reçues, quel que soit l'ordre des
     * modifications ; une modification inapplicable est signalée.
     *
     * @param  array<string, array<string, mixed>>  $lignes
     * @param  array<string, mixed>  $donnees
     * @param  list<int>  $rangs  rangs dans le repas des photos transmises
     *
     * @throws EchecLlm réponse sans texte ni modification
     */
    public static function appliquer(array $lignes, array $donnees, string $mention, array $rangs = []): Correction
    {
        $cles = array_keys($lignes);
        $changements = [];
        $touchees = [];

        foreach (is_array($donnees['modifications'] ?? null) ? $donnees['modifications'] : [] as $modification) {
            if (! is_array($modification)) {
                continue;
            }

            if (($modification['action'] ?? null) === 'ajouter') {
                $imposee = ($modification['valeur_de_l_utilisateur'] ?? false) === true;
                $traduit = EstimationRepas::ligne($modification, $imposee);

                if ($traduit === null) {
                    $changements[] = 'Non appliqué : ajout d\'un aliment sans nom.';

                    continue;
                }

                $photo = is_numeric($modification['photo'] ?? null) ? (int) $modification['photo'] - 1 : -1;
                $cle = (string) Str::uuid();
                $lignes[$cle] = [...self::avecDefauts($traduit['ligne'], $modification, $imposee), 'photo' => in_array($photo, $rangs, true) ? $photo : null];
                $touchees[] = $cle;
                $changements[] = 'Ajouté : '.self::decrire($lignes[$cle]).'.'.self::origine($traduit['officiel']);

                continue;
            }

            $cle = is_numeric($modification['ligne'] ?? null) ? ($cles[(int) $modification['ligne'] - 1] ?? null) : null;

            if ($cle === null || ! isset($lignes[$cle])) {
                $changements[] = 'Non appliqué : l\'assistant a désigné un aliment absent du repas.';

                continue;
            }

            $ancienne = $lignes[$cle];
            $avant = self::decrire($ancienne);

            if (($modification['action'] ?? null) === 'retirer') {
                unset($lignes[$cle]);
                $changements[] = "Retiré : {$avant}.";

                continue;
            }

            ['ligne' => $lignes[$cle], 'officiel' => $officiel] = self::modifier($lignes[$cle], $modification);
            $apres = self::decrire($lignes[$cle]);

            // seuls les glucides, lipides ou fibres changent : les montrer, sinon la ligne semblerait inchangée
            if ($apres === $avant) {
                $avant .= self::decrireLesDeduits($ancienne);
                $apres .= self::decrireLesDeduits($lignes[$cle]);
            }

            if ($apres !== $avant) {
                $touchees[] = $cle;
                $changements[] = "Modifié : {$avant} → {$apres}.".self::origine($officiel);
            } else {
                $changements[] = "Sans effet : {$avant}.";
            }
        }

        $reponse = is_string($donnees['reponse'] ?? null) ? trim($donnees['reponse']) : '';

        if ($reponse === '' && $changements === []) {
            throw new EchecLlm('L\'assistant n\'a rien répondu d\'exploitable : reformulez votre message.');
        }

        return new Correction(
            reponse: $reponse,
            lignes: $lignes,
            changements: $changements,
            aCompleter: array_values(array_map(
                fn (string $cle): string => (string) $lignes[$cle]['label'],
                array_filter(array_unique($touchees), fn (string $cle): bool => isset($lignes[$cle]) && ! is_numeric($lignes[$cle]['kcal'] ?? null)),
            )),
            mention: $mention,
        );
    }

    /**
     * Une ligne modifiée. Même aliment et même unité : ses valeurs de référence
     * sont gardées, sauf si l'utilisateur les conteste. Autre aliment ou autre
     * unité : elles sont établies comme pour une estimation.
     *
     * @param  array<string, mixed>  $ligne
     * @param  array<mixed>  $modification
     * @return array{ligne: array<string, mixed>, officiel: ?array{libelle: string, nom: string, proteines_seules: bool}}
     */
    private static function modifier(array $ligne, array $modification): array
    {
        $imposee = ($modification['valeur_de_l_utilisateur'] ?? false) === true;
        $libelle = is_string($modification['libelle'] ?? null) && trim($modification['libelle']) !== '' ? mb_substr(trim($modification['libelle']), 0, 150) : (string) ($ligne['label'] ?? '');
        $unite = is_string($modification['unite'] ?? null) && array_key_exists($modification['unite'], MealItem::UNITES) ? $modification['unite'] : (string) ($ligne['unit'] ?? 'portion');
        $quantite = is_numeric($modification['quantite'] ?? null) ? round((float) $modification['quantite'], 1) : 0.0;
        $quantite = $quantite > 0 ? $quantite : (is_numeric($ligne['quantity'] ?? null) ? (float) $ligne['quantity'] : null);

        if (ReferenceFood::normaliser($libelle) !== ReferenceFood::normaliser((string) ($ligne['label'] ?? '')) || $unite !== (string) ($ligne['unit'] ?? 'portion')) {
            $traduit = EstimationRepas::ligne(['libelle' => $libelle, 'quantite' => $quantite, 'unite' => $unite] + $modification, $imposee);

            return $traduit === null
                ? ['ligne' => $ligne, 'officiel' => null]
                : ['ligne' => [...$ligne, ...self::avecDefauts($traduit['ligne'], $modification, $imposee)], 'officiel' => $traduit['officiel']];
        }

        $kcalDonnees = $imposee ? EstimationRepas::valeurDonnee($modification['kcal_reference'] ?? null) : null;
        $kcal = $kcalDonnees ?? self::reference($ligne, 'kcal', 'kcal_reference');
        $nutriments = [];

        foreach (Nutriment::cases() as $nutriment) {
            $prefixe = $nutriment->value;
            $donnee = $imposee ? EstimationRepas::valeurDonnee($modification[$nutriment->champAssistant()] ?? null) : null;
            $valeur = $donnee ?? self::reference($ligne, $nutriment->champ(), $prefixe.'_reference');
            $nutriments += [
                $nutriment->champ() => $quantite === null || $valeur === null ? $ligne[$nutriment->champ()] ?? null : MealItem::grammes($valeur, $quantite, $unite),
                $prefixe.'_reference' => $valeur,
                $prefixe.'_source' => $donnee === null ? $ligne[$prefixe.'_source'] ?? null : null,
                $prefixe.'_unite_changee' => false,
            ];
        }

        return ['officiel' => null, 'ligne' => self::sansQuantite([
            ...$ligne,
            'label' => $libelle,
            'quantity' => $quantite,
            'unit' => $unite,
            'kcal' => $quantite === null || $kcal === null ? $ligne['kcal'] ?? null : MealItem::calories($kcal, $quantite, $unite),
            'kcal_reference' => $kcal,
            'kcal_source' => $kcalDonnees === null ? $ligne['kcal_source'] ?? null : null,
            'kcal_unite_changee' => false,
            ...$nutriments,
        ], $modification, $imposee)];
    }

    /**
     * Ligne nouvelle, renommée ou changée d'unité, avec les valeurs de référence
     * à reprendre si l'utilisateur vide un champ. Une valeur qu'il a donnée n'en
     * est pas une : le champ vidé suivra alors les tables.
     *
     * @param  array<string, mixed>  $ligne
     * @param  array<mixed>  $modification
     * @return array<string, mixed>
     */
    private static function avecDefauts(array $ligne, array $modification, bool $imposee): array
    {
        foreach (['kcal' => 'kcal_reference', 'protein' => 'proteines_reference'] as $prefixe => $champ) {
            $donnee = $imposee && EstimationRepas::valeurDonnee($modification[$champ] ?? null) !== null;
            $ligne[$prefixe.'_defaut'] = $donnee ? null : $ligne[$prefixe.'_reference'];
            $ligne[$prefixe.'_source'] = null;
            $ligne[$prefixe.'_unite_changee'] = false;
        }

        foreach (Nutriment::deduits() as $nutriment) {
            $ligne[$nutriment->value.'_source'] = null;
            $ligne[$nutriment->value.'_unite_changee'] = false;
        }

        return self::sansQuantite($ligne, $modification, $imposee);
    }

    /**
     * Aliment sans quantité : une valeur donnée par l'utilisateur vaut pour
     * l'aliment entier, et non pour 100 g.
     *
     * @param  array<string, mixed>  $ligne
     * @param  array<mixed>  $modification
     * @return array<string, mixed>
     */
    private static function sansQuantite(array $ligne, array $modification, bool $imposee): array
    {
        if (! $imposee || is_numeric($ligne['quantity'] ?? null)) {
            return $ligne;
        }

        $kcal = EstimationRepas::valeurDonnee($modification['kcal_reference'] ?? null);

        if ($kcal !== null) {
            $ligne = [...$ligne, 'kcal' => (int) round($kcal), 'kcal_reference' => null];
        }

        foreach (Nutriment::cases() as $nutriment) {
            $grammes = EstimationRepas::valeurDonnee($modification[$nutriment->champAssistant()] ?? null);

            if ($grammes !== null) {
                $ligne = [...$ligne, $nutriment->champ() => round($grammes, 1), $nutriment->value.'_reference' => null];
            }
        }

        return $ligne;
    }

    /**
     * Mention d'une valeur prise dans la table officielle (FR-71).
     *
     * @param  ?array{libelle: string, nom: string, proteines_seules: bool}  $officiel
     */
    private static function origine(?array $officiel): string
    {
        return $officiel === null ? '' : sprintf(' %s : « %s » (%s).', $officiel['proteines_seules'] ? 'Protéines officielles' : 'Valeurs officielles', $officiel['nom'], Ciqual::MENTION);
    }

    /**
     * Valeur de référence d'une ligne : celle du formulaire, à défaut (repas
     * enregistré, valeur saisie) celle que sa quantité permet de retrouver.
     *
     * @param  array<string, mixed>  $ligne
     */
    private static function reference(array $ligne, string $champ, string $champReference): ?float
    {
        if (is_numeric($ligne[$champReference] ?? null)) {
            return (float) $ligne[$champReference];
        }

        if (! is_numeric($ligne[$champ] ?? null) || ! is_numeric($ligne['quantity'] ?? null) || (float) $ligne['quantity'] <= 0) {
            return null;
        }

        return MealItem::reference((float) $ligne[$champ], (float) $ligne['quantity'], (string) ($ligne['unit'] ?? ''));
    }

    /**
     * @param  array<string, mixed>  $ligne
     */
    private static function decrire(array $ligne): string
    {
        return implode(', ', array_filter([
            (string) ($ligne['label'] ?? ''),
            is_numeric($ligne['quantity'] ?? null) ? self::decimal((float) $ligne['quantity']).' '.($ligne['unit'] ?? '') : '',
            is_numeric($ligne['kcal'] ?? null) ? Nombre::entier((int) $ligne['kcal']).' kcal' : 'calories à saisir',
            is_numeric($ligne['protein_g'] ?? null) ? self::decimal((float) $ligne['protein_g']).' g de protéines' : '',
        ]));
    }

    /**
     * @param  array<string, mixed>  $ligne
     */
    private static function decrireLesDeduits(array $ligne): string
    {
        $resume = NutrimentsDuRepas::resume([$ligne]);

        return $resume === null ? '' : ', '.mb_strtolower($resume);
    }

    /**
     * Ligne transmise au modèle, avec les valeurs de référence qu'il peut
     * laisser inchangées.
     *
     * @param  array<string, mixed>  $ligne
     */
    private static function decrirePourLeModele(array $ligne): string
    {
        $kcal = self::reference($ligne, 'kcal', 'kcal_reference');
        $nutriments = '';

        foreach (Nutriment::cases() as $nutriment) {
            $valeur = self::reference($ligne, $nutriment->champ(), $nutriment->value.'_reference');
            $nutriments .= $valeur === null ? '' : ', '.$nutriment->champAssistant().' '.round($valeur, 1);
        }

        return self::decrire($ligne).(is_numeric($ligne['quantity'] ?? null) ? '' : ' (sans quantité)').($kcal === null ? '' : sprintf(
            ' (kcal_reference %s%s)',
            round($kcal, 1),
            $nutriments,
        ));
    }

    private static function decimal(float $nombre): string
    {
        return str_replace('.', ',', (string) round($nombre, 1));
    }
}
