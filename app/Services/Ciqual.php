<?php

namespace App\Services;

use Illuminate\Support\Str;
use RuntimeException;

/**
 * Table officielle de composition des aliments Ciqual 2025 (FR-71) : calories
 * et protéines pour 100 g, et si elles sont connues glucides, lipides et fibres
 * (FR-80), commune à tous les comptes et en lecture seule.
 *
 * Source : Anses, table Ciqual 2025 (doi:10.5281/zenodo.17550133), licence
 * CC BY 4.0. `database/data/ciqual_2025.csv` en est un extrait,
 * produit par `php artisan miam:extraire-ciqual` : énergie au sens du
 * règlement UE 1169/2011 et protéines N × 6,25, comme sur les étiquettes ;
 * aliments sans l'une de ces valeurs et aliments infantiles omis.
 *
 * Un nom Ciqual commence par l'aliment, puis le précise (« Riz blanc, cuit, sans
 * sel ajouté ») : les mots avant la première virgule pèsent donc le plus.
 *
 * @phpstan-type Aliment array{code: string, nom: string, kcal: float, proteines: float, glucides: ?float, lipides: ?float, fibres: ?float}
 * @phpstan-type Indexe array{code: string, nom: string, kcal: float, proteines: float, glucides: ?float, lipides: ?float, fibres: ?float, tete: list<string>, mots: list<string>, taux: list<array{float, float}>}
 */
final class Ciqual
{
    public const FICHIER = 'data/ciqual_2025.csv';

    public const MENTION = 'Anses, table Ciqual 2025';

    public const SOURCE = 'https://doi.org/10.5281/zenodo.17550133';

    public const LICENCE = 'https://creativecommons.org/licenses/by/4.0/deed.fr';

    private const LONGUEUR_NOM = 150;

    /**
     * Écart avec les valeurs connues ou estimées au-delà duquel une
     * correspondance est douteuse : en part, et au moins en kcal ou en grammes.
     */
    public const ECART_ADMIS = 0.2;

    public const ECART_ADMIS_KCAL = 8;

    public const ECART_ADMIS_PROTEINES = 2;

    private const MOTS_VIDES = ['de', 'du', 'des', 'd', 'la', 'le', 'les', 'l', 'et', 'ou', 'a', 'à', 'au', 'aux', 'en', 'un', 'une', 'avec', 'sans', 'sur', 'par', 'pour', 'ex', 'environ', 'type'];

    /**
     * Précisions utiles pour départager deux aliments, mais non pour les
     * reconnaître ; formes réduites par {@see self::mots()}.
     */
    private const PRECISIONS = ['cuit', 'cru', 'natur', 'frai', 'moyen', 'aliment', 'petit', 'sel', 'ajoute'];

    /**
     * Transformations qui font un autre aliment : si le texte ne les nomme pas,
     * elles excluent la correspondance et reculent l'aliment dans la recherche.
     */
    private const TRANSFORMATIONS = ['frit', 'fume', 'pane', 'sec', 'sech', 'allege', 'confit', 'surgele', 'poudr', 'marine', 'grille', 'sale', 'sucre', 'enrichi', 'combine'];

    /**
     * @var list<Indexe>|null
     */
    private static ?array $aliments = null;

    /**
     * Aliments dont le nom contient tous les mots du texte (ou leur début), les
     * plus proches d'abord : l'aliment avant ses dérivés (« riz » avant « farine
     * de riz ») et ses transformations (« œuf » avant « œuf en poudre »).
     *
     * @return list<Aliment>
     */
    public static function chercher(string $texte, int $limite = 30): array
    {
        $mots = self::mots($texte);

        if ($mots === []) {
            return [];
        }

        $debut = self::premierMotEntier($texte);
        $taux = self::taux($texte);
        $trouves = [];

        foreach (self::aliments() as $aliment) {
            foreach ($mots as $mot) {
                if (! self::contient($aliment['mots'], $mot)) {
                    continue 2;
                }
            }

            $trouves[] = [
                'aliment' => $aliment,
                'ecart' => self::ecart($mots, $aliment)
                    + 5 * count(array_diff($mots, $aliment['mots'])) // simple début de mot
                    + 12 * count(self::transformationsNonNommees($mots, array_diff($aliment['mots'], array_intersect(['sech'], $aliment['tete'])))) // « pâtes sèches » : leur nom courant
                    + ($taux === [] || self::memeTaux($taux, $aliment['taux']) ? 0 : 15)
                    + (self::contient($mots, $aliment['tete'][0] ?? '', inverse: true) ? 0 : 12)
                    // « pates » : « Pâtes » avant « Pâte », que la forme réduite confond
                    - (str_starts_with(Str::ascii(mb_strtolower($aliment['nom'])), $debut) ? 12 : 0),
            ];
        }

        usort($trouves, fn (array $a, array $b): int => $a['ecart'] <=> $b['ecart']);

        return array_map(fn (array $trouve): array => self::sansIndex($trouve['aliment']), array_slice($trouves, 0, $limite));
    }

    /**
     * Aliment officiel qui correspond à ce libellé, ou `null` en cas de doute.
     *
     * Son nom commence par le même mot, contient tous les mots significatifs du
     * libellé et n'en ajoute pas à son nom principal ; ses calories, et ses
     * protéines si elles sont connues, confirment celles données. Si plusieurs
     * aliments conviennent avec des protéines différentes (morceaux de viande,
     * cru ou cuit), aucun n'est retenu.
     *
     * @return ?Aliment
     */
    public static function correspondance(string $libelle, float $kcalPour100, ?float $proteinesPour100 = null): ?array
    {
        $mots = self::mots((string) preg_replace('/\(chair\)/iu', '', $libelle));
        $significatifs = array_values(array_diff($mots, self::PRECISIONS));
        $taux = self::taux($libelle);

        if ($significatifs === []) {
            return null;
        }

        $candidats = array_filter(self::aliments(), fn (array $aliment): bool => self::proche($aliment['kcal'], $kcalPour100, self::ECART_ADMIS_KCAL)
            && ($proteinesPour100 === null || self::proche($aliment['proteines'], $proteinesPour100, self::ECART_ADMIS_PROTEINES))
            && array_diff($significatifs, $aliment['mots']) === []
            && (array_values(array_diff($aliment['tete'], self::PRECISIONS))[0] ?? null) === $significatifs[0]
            && array_diff($aliment['tete'], $mots, self::PRECISIONS) === []
            && ($taux === [] || self::memeTaux($taux, $aliment['taux']))
            && self::transformationsNonNommees($mots, $aliment['mots']) === []
            && ! self::cuissonOpposee($mots, $aliment['mots']));

        if ($candidats === []) {
            return null;
        }

        $proteines = array_column($candidats, 'proteines');

        if (! self::proche(max($proteines), min($proteines), self::ECART_ADMIS_PROTEINES)) {
            return null;
        }

        // à valeurs proches, un aliment cuit ou en conserve n'est retenu d'abord que si le libellé le dit
        $ecart = fn (array $aliment): float => self::ecart($mots, $aliment) + (array_intersect(['cuit', 'appertise'], array_diff($aliment['mots'], $mots)) === [] ? 0 : 4) + 10 * abs($aliment['kcal'] - $kcalPour100) / max($kcalPour100, 1);
        usort($candidats, fn (array $a, array $b): int => $ecart($a) <=> $ecart($b));

        return self::sansIndex($candidats[0]);
    }

    /**
     * Aliment le plus proche d'un libellé en texte libre, pour un ordre de
     * grandeur : à la différence de {@see self::correspondance()}, aucune valeur
     * connue ne le confirme. Son nom commence par le même mot et contient tous
     * les mots significatifs du libellé ; `null` sinon.
     *
     * @return ?Aliment
     */
    public static function plusProche(string $libelle): ?array
    {
        $mots = self::mots($libelle);
        $significatifs = array_values(array_diff($mots, self::PRECISIONS));

        if ($significatifs === []) {
            return null;
        }

        $meilleur = null;
        $moindreEcart = INF;

        foreach (self::aliments() as $aliment) {
            if ((array_values(array_diff($aliment['tete'], self::PRECISIONS))[0] ?? null) !== $significatifs[0] || array_diff($significatifs, $aliment['mots']) !== []) {
                continue;
            }

            $ecart = self::ecart($mots, $aliment) + 12 * count(self::transformationsNonNommees($mots, $aliment['mots']));

            if ($ecart < $moindreEcart) {
                [$meilleur, $moindreEcart] = [$aliment, $ecart];
            }
        }

        return $meilleur === null ? null : self::sansIndex($meilleur);
    }

    /**
     * Nom à enregistrer, borné à la longueur admise pour un aliment. Un nom coupé
     * garde son code Ciqual, sans quoi deux aliments pourraient se confondre.
     *
     * @param  Aliment  $aliment
     */
    public static function nomEnregistrable(array $aliment): string
    {
        return mb_strlen($aliment['nom']) <= self::LONGUEUR_NOM
            ? $aliment['nom']
            : mb_substr($aliment['nom'], 0, self::LONGUEUR_NOM - 12).'… ('.$aliment['code'].')';
    }

    /**
     * @return ?Aliment
     */
    public static function parCode(string $code): ?array
    {
        foreach (self::aliments() as $aliment) {
            if ($aliment['code'] === $code) {
                return self::sansIndex($aliment);
            }
        }

        return null;
    }

    /**
     * Tous les aliments, dans l'ordre du fichier.
     *
     * @return list<Aliment>
     */
    public static function tous(): array
    {
        return array_map(self::sansIndex(...), self::aliments());
    }

    /**
     * Éloignement entre les mots cherchés et un aliment : mots en trop, surtout
     * dans son nom principal ; cuit au lieu de cru, ou l'inverse.
     *
     * @param  list<string>  $mots
     * @param  Indexe  $aliment
     */
    private static function ecart(array $mots, array $aliment): float
    {
        $enTrop = fn (array $deLAliment): int => count(array_filter($deLAliment, fn (string $mot): bool => ! self::contient($mots, $mot, inverse: true)));

        return 10 * $enTrop(array_diff($aliment['tete'], self::PRECISIONS)) + $enTrop($aliment['mots']) + (self::cuissonOpposee($mots, $aliment['mots']) ? 8 : 0) - (in_array('moyen', $aliment['mots'], true) ? 3 : 0);
    }

    private static function proche(float $valeur, float $reference, float $ecartMinimal): bool
    {
        return abs($valeur - $reference) <= max(self::ECART_ADMIS * $reference, $ecartMinimal);
    }

    /**
     * @param  list<string>  $mots
     * @param  list<string>  $deLAliment
     * @return array<int, string>
     */
    private static function transformationsNonNommees(array $mots, array $deLAliment): array
    {
        return array_diff(array_intersect(self::TRANSFORMATIONS, $deLAliment), $mots);
    }

    /**
     * Pourcentages du texte (matière grasse, cacao…), sous forme d'intervalles :
     * « 5 % » donne [5, 5], « 2-3% » donne [2, 3].
     *
     * @return list<array{float, float}>
     */
    private static function taux(string $texte): array
    {
        preg_match_all('/(\d+(?:[.,]\d+)?)(?:\s*(?:-|à)\s*(\d+(?:[.,]\d+)?))?\s*%/u', $texte, $trouves, PREG_SET_ORDER);
        $nombre = fn (string $valeur): float => (float) str_replace(',', '.', $valeur);

        return array_map(fn (array $taux): array => [$nombre($taux[1]), $nombre($taux[2] ?? $taux[1])], $trouves);
    }

    /**
     * @param  list<array{float, float}>  $cherches
     * @param  list<array{float, float}>  $deLAliment
     */
    private static function memeTaux(array $cherches, array $deLAliment): bool
    {
        return array_any($cherches, fn (array $cherche): bool => array_any(
            $deLAliment,
            fn (array $taux): bool => $cherche[0] <= $taux[1] && $cherche[1] >= $taux[0],
        ));
    }

    /**
     * Premier mot utile du texte, sans accents mais entier.
     */
    private static function premierMotEntier(string $texte): string
    {
        $mots = array_diff(preg_split('/[^\p{L}]+/u', mb_strtolower($texte), flags: PREG_SPLIT_NO_EMPTY) ?: [], self::MOTS_VIDES);

        return Str::ascii((string) reset($mots));
    }

    /**
     * L'un est cru, l'autre cuit ou en conserve.
     *
     * @param  list<string>  $mots
     * @param  list<string>  $deLAliment
     */
    private static function cuissonOpposee(array $mots, array $deLAliment): bool
    {
        return (in_array('cuit', $mots, true) && in_array('cru', $deLAliment, true) && ! in_array('cuit', $deLAliment, true))
            || (in_array('cru', $mots, true) && array_intersect(['cuit', 'appertise'], $deLAliment) !== []);
    }

    /**
     * Le mot est dans la liste, au moins par son début s'il a trois lettres.
     *
     * @param  list<string>  $liste
     * @param  bool  $inverse  c'est le mot de la liste qui peut être incomplet
     */
    private static function contient(array $liste, string $mot, bool $inverse = false): bool
    {
        foreach ($liste as $candidat) {
            [$long, $court] = $inverse ? [$mot, $candidat] : [$candidat, $mot];

            if ($long === $court || (strlen($court) >= 3 && str_starts_with($long, $court))) {
                return true;
            }
        }

        return false;
    }

    /**
     * Mots d'un texte sans accents, pluriel ni féminin. La marque du féminin est
     * retirée avant les accents : « pâte » et « pâté » restent distincts.
     *
     * @return list<string>
     */
    public static function mots(string $texte): array
    {
        $mots = array_diff(preg_split('/[^\p{L}]+/u', mb_strtolower($texte), flags: PREG_SPLIT_NO_EMPTY) ?: [], self::MOTS_VIDES);

        return array_values(array_unique(array_map(
            fn (string $mot): string => Str::ascii(mb_strlen($mot) > 3 ? (string) preg_replace('/e$/u', '', (string) preg_replace('/[sx]$/u', '', $mot)) : $mot),
            $mots,
        )));
    }

    /**
     * @param  Indexe  $aliment
     * @return Aliment
     */
    private static function sansIndex(array $aliment): array
    {
        return [
            'code' => $aliment['code'], 'nom' => $aliment['nom'], 'kcal' => $aliment['kcal'], 'proteines' => $aliment['proteines'],
            'glucides' => $aliment['glucides'], 'lipides' => $aliment['lipides'], 'fibres' => $aliment['fibres'],
        ];
    }

    /**
     * @return list<Indexe>
     */
    private static function aliments(): array
    {
        if (self::$aliments !== null) {
            return self::$aliments;
        }

        $chemin = database_path(self::FICHIER);
        $fichier = is_readable($chemin) ? fopen($chemin, 'r') : false;

        if ($fichier === false) {
            throw new RuntimeException("Table Ciqual introuvable ou illisible : {$chemin}.");
        }

        fgetcsv($fichier, escape: ''); // en-tête
        $aliments = [];

        while (is_array($ligne = fgetcsv($fichier, escape: ''))) {
            [$code, $nom, $kcal, $proteines, $glucides, $lipides, $fibres] = array_map(strval(...), $ligne);
            $connue = fn (string $valeur): ?float => $valeur === '' ? null : (float) $valeur;
            $utile = (string) preg_replace('/\bsans précision\b/iu', '', $nom); // « Tomate sans précision, crue » : une tomate crue
            $aliments[] = [
                'code' => $code, 'nom' => $nom, 'kcal' => (float) $kcal, 'proteines' => (float) $proteines,
                'glucides' => $connue($glucides), 'lipides' => $connue($lipides), 'fibres' => $connue($fibres),
                'tete' => self::mots((string) preg_replace('/\(.*?\)|,.*$/u', '', $utile)),
                'mots' => self::mots($utile),
                'taux' => self::taux($nom),
            ];
        }

        fclose($fichier);

        return self::$aliments = $aliments;
    }
}
