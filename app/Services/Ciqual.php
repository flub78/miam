<?php

namespace App\Services;

use Illuminate\Support\Str;
use RuntimeException;

/**
 * Table officielle de composition des aliments Ciqual 2025 (FR-71) : calories
 * et protéines pour 100 g, commune à tous les comptes et en lecture seule.
 *
 * Source : Anses, table Ciqual 2025 (doi:10.5281/zenodo.17550133), licence
 * CC BY 4.0. `database/data/ciqual_2025.csv` en est un extrait : énergie au sens du
 * règlement UE 1169/2011 et protéines N × 6,25, comme sur les étiquettes ;
 * aliments sans l'une de ces valeurs et aliments infantiles omis.
 *
 * Un nom Ciqual commence par l'aliment, puis le précise (« Riz blanc, cuit, sans
 * sel ajouté ») : les mots avant la première virgule pèsent donc le plus.
 *
 * @phpstan-type Aliment array{code: string, nom: string, kcal: float, proteines: float}
 * @phpstan-type Indexe array{code: string, nom: string, kcal: float, proteines: float, tete: list<string>, mots: list<string>}
 */
final class Ciqual
{
    public const FICHIER = 'data/ciqual_2025.csv';

    public const MENTION = 'Anses, table Ciqual 2025';

    /**
     * Écart de calories, avec l'estimation, au-delà duquel une correspondance
     * n'est pas sûre (cru au lieu de cuit, par exemple) : en part et en kcal.
     */
    public const ECART_ADMIS = 0.2;

    public const ECART_ADMIS_KCAL = 8;

    private const MOTS_VIDES = ['de', 'du', 'des', 'd', 'la', 'le', 'les', 'l', 'et', 'ou', 'a', 'à', 'au', 'aux', 'en', 'un', 'une', 'avec', 'sans', 'sur', 'par', 'pour', 'ex', 'environ', 'type'];

    /**
     * Précisions utiles pour départager deux aliments, mais non pour les
     * reconnaître ; formes réduites par {@see self::mots()}.
     */
    private const PRECISIONS = ['cuit', 'cru', 'natur', 'frai', 'moyen', 'aliment', 'petit', 'sel', 'ajoute'];

    /**
     * Transformations qui font un autre aliment : elles excluent la
     * correspondance si le libellé ne les nomme pas.
     */
    private const TRANSFORMATIONS = ['frit', 'fume', 'pane', 'sec', 'sech', 'allege', 'confit', 'surgele', 'poudr', 'marine'];

    /**
     * @var list<Indexe>|null
     */
    private static ?array $aliments = null;

    /**
     * Aliments dont le nom contient tous les mots du texte (ou leur début), les
     * plus proches d'abord.
     *
     * @return list<Aliment>
     */
    public static function chercher(string $texte, int $limite = 30): array
    {
        $mots = self::mots($texte);

        if ($mots === []) {
            return [];
        }

        $debut = mb_strtolower(explode(' ', trim($texte))[0]);
        $trouves = [];

        foreach (self::aliments() as $aliment) {
            foreach ($mots as $mot) {
                if (! self::contient($aliment['mots'], $mot)) {
                    continue 2;
                }
            }

            // le mot entier avant un simple début, l'aliment avant ses dérivés (« riz » avant « farine de riz »)
            $ecart = self::ecart($mots, $aliment) + 5 * count(array_diff($mots, $aliment['mots']))
                + (self::contient($mots, $aliment['tete'][0] ?? '', inverse: true) ? 0 : 12)
                // « pâtes » avant « pâté » et « pâte », que la recherche confond
                - (str_starts_with(mb_strtolower($aliment['nom']), $debut) ? 12 : 0);
            $trouves[] = ['ecart' => $ecart, 'aliment' => $aliment];
        }

        usort($trouves, fn (array $a, array $b): int => $a['ecart'] <=> $b['ecart']);

        return array_map(fn (array $trouve): array => self::sansIndex($trouve['aliment']), array_slice($trouves, 0, $limite));
    }

    /**
     * Aliment officiel qui correspond sûrement à ce libellé : il en a tous les
     * mots significatifs, n'en ajoute pas à son nom principal, et ses calories
     * confirment celles déjà connues ou estimées. `null` en cas de doute.
     *
     * @return ?Aliment
     */
    public static function correspondance(string $libelle, float $kcalPour100): ?array
    {
        $mots = self::mots((string) preg_replace('/\(chair\)/iu', '', $libelle));
        $significatifs = array_diff($mots, self::PRECISIONS);
        $meilleur = null;

        if ($significatifs === []) {
            return null;
        }

        foreach (self::aliments() as $aliment) {
            $difference = abs($aliment['kcal'] - $kcalPour100);

            if ($difference > max(self::ECART_ADMIS * $kcalPour100, self::ECART_ADMIS_KCAL)
                || array_diff($significatifs, $aliment['mots']) !== []
                || array_diff($aliment['tete'], $mots, self::PRECISIONS) !== []
                || array_diff(array_intersect(self::TRANSFORMATIONS, $aliment['mots']), $mots) !== []
                || self::cuissonOpposee($mots, $aliment['mots'])) {
                continue;
            }

            $ecart = self::ecart($mots, $aliment) + 10 * $difference / max($kcalPour100, 1);

            if ($meilleur === null || $ecart < $meilleur['ecart']) {
                $meilleur = ['ecart' => $ecart, 'aliment' => $aliment];
            }
        }

        return $meilleur === null ? null : self::sansIndex($meilleur['aliment']);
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
     * Éloignement entre les mots cherchés et un aliment : mots en trop, surtout
     * dans son nom principal ; cuit au lieu de cru, ou l'inverse.
     *
     * @param  list<string>  $mots
     * @param  Indexe  $aliment
     */
    private static function ecart(array $mots, array $aliment): float
    {
        $enTrop = fn (array $deLAliment): int => count(array_filter($deLAliment, fn (string $mot): bool => ! self::contient($mots, $mot, inverse: true)));

        return 10 * $enTrop($aliment['tete']) + $enTrop($aliment['mots']) + (self::cuissonOpposee($mots, $aliment['mots']) ? 8 : 0) - (in_array('moyen', $aliment['mots'], true) ? 3 : 0);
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
    private static function mots(string $texte): array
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
        return ['code' => $aliment['code'], 'nom' => $aliment['nom'], 'kcal' => $aliment['kcal'], 'proteines' => $aliment['proteines']];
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
            [$code, $nom, $kcal, $proteines] = array_map(strval(...), $ligne);
            $aliments[] = [
                'code' => $code, 'nom' => $nom, 'kcal' => (float) $kcal, 'proteines' => (float) $proteines,
                'tete' => self::mots((string) preg_replace('/\(.*?\)|,.*$/u', '', $nom)),
                'mots' => self::mots($nom),
            ];
        }

        fclose($fichier);

        return self::$aliments = $aliments;
    }
}
