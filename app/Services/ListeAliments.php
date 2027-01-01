<?php

namespace App\Services;

use App\Enums\OrigineAliment;
use App\Models\ReferenceFood;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/**
 * Aliments de la table de l'utilisateur connecté, de la table officielle ou des
 * deux, cherchés, triés et paginés ensemble (FR-79).
 *
 * La table officielle est un fichier, pas une table de la base : la réunion se
 * fait donc en mémoire. Un aliment officiel est présenté comme une entrée jamais
 * enregistrée, d'identifiant négatif pour ne pas se confondre avec une vraie.
 *
 * @phpstan-import-type Aliment from Ciqual
 *
 * @phpstan-type Ligne array{label: string, kcal_per_100: string|float|null, protein_per_100: string|float|null, carb_per_100: string|float|null, fat_per_100: string|float|null, fiber_per_100: string|float|null, kcal_per_unit: ?string, protein_per_unit: ?string, cle: string, entree: ?ReferenceFood, officiel: ?Aliment}
 */
final class ListeAliments
{
    public const TRIS = ['label', 'kcal_per_100', 'protein_per_100', 'carb_per_100', 'fat_per_100', 'fiber_per_100', 'kcal_per_unit', 'protein_per_unit'];

    /**
     * @param  list<OrigineAliment>  $origines
     * @param  ?bool  $parPortion  `true` : valeur par portion ; `false` : pour 100 g ; `null` : toutes
     * @return LengthAwarePaginator<int, ReferenceFood>
     */
    public static function page(array $origines, string $recherche = '', ?bool $parPortion = null, ?string $tri = null, bool $decroissant = false, int $page = 1, int $parPage = 10): LengthAwarePaginator
    {
        $mots = preg_split('/[^a-z0-9%]+/', self::simplifier($recherche), flags: PREG_SPLIT_NO_EMPTY) ?: [];

        $aliments = self::lignes($origines)
            ->filter(fn (array $ligne): bool => array_all($mots, fn (string $mot): bool => self::contient($ligne['cle'], $mot)))
            ->when($parPortion !== null, fn (Collection $lignes): Collection => $lignes->whereNotNull($parPortion ? 'kcal_per_unit' : 'kcal_per_100'));

        $tri = in_array($tri, self::TRIS, true) ? $tri : null;
        $aliments = $tri === null && $mots !== [] ? self::classer($aliments, $recherche, $mots[0]) : self::trier($aliments, $tri ?? 'label', $decroissant);
        $parPage = max(1, $parPage);
        $page = max(1, min($page, (int) ceil($aliments->count() / $parPage)));

        return new LengthAwarePaginator(
            $aliments->forPage($page, $parPage)->map(fn (array $ligne): ReferenceFood => $ligne['entree'] ?? self::entreeOfficielle($ligne['officiel']))->values(),
            $aliments->count(),
            $parPage,
            $page,
        );
    }

    /**
     * Aliment de cet identifiant, affiché ou non : un de l'utilisateur connecté,
     * ou un officiel s'il est négatif ; `null` s'il n'existe pas.
     */
    public static function trouver(int $identifiant): ?ReferenceFood
    {
        if ($identifiant > 0) {
            return ReferenceFood::query()->find($identifiant);
        }

        $aliment = Ciqual::parCode((string) -$identifiant);

        return $aliment === null ? null : self::entreeOfficielle($aliment);
    }

    public static function origine(ReferenceFood $aliment): OrigineAliment
    {
        return $aliment->exists ? OrigineAliment::Personnelle : OrigineAliment::Officielle;
    }

    /**
     * @param  list<OrigineAliment>  $origines
     * @return Collection<int, Ligne>
     */
    private static function lignes(array $origines): Collection
    {
        /** @var list<Ligne> $lignes */
        $lignes = [];

        if (in_array(OrigineAliment::Personnelle, $origines, true)) {
            foreach (ReferenceFood::query()->get() as $entree) {
                $lignes[] = [...$entree->only(self::TRIS), 'cle' => self::simplifier($entree->label), 'entree' => $entree, 'officiel' => null];
            }
        }

        if (in_array(OrigineAliment::Officielle, $origines, true)) {
            foreach (Ciqual::tous() as $aliment) {
                $lignes[] = [
                    'label' => $aliment['nom'], 'kcal_per_100' => $aliment['kcal'], 'protein_per_100' => $aliment['proteines'],
                    'carb_per_100' => $aliment['glucides'], 'fat_per_100' => $aliment['lipides'], 'fiber_per_100' => $aliment['fibres'],
                    'kcal_per_unit' => null, 'protein_per_unit' => null,
                    'cle' => self::simplifier($aliment['nom']), 'entree' => null, 'officiel' => $aliment,
                ];
            }
        }

        return new Collection($lignes);
    }

    /**
     * Le nom contient ce mot, même incomplet ; un pluriel trouve aussi le singulier.
     */
    private static function contient(string $nom, string $mot): bool
    {
        return str_contains($nom, $mot)
            || (strlen($mot) > 3 && preg_match('/^[a-z]+[sx]$/', $mot) === 1 && preg_match('/\b'.substr($mot, 0, -1).'\b/', $nom) === 1);
    }

    /**
     * Résultats d'une recherche : d'abord les aliments de l'utilisateur, ceux dont
     * le nom commence par le mot cherché en tête, puis les officiels du plus
     * proche au moins proche.
     *
     * @param  Collection<int, Ligne>  $lignes
     * @return Collection<int, Ligne>
     */
    private static function classer(Collection $lignes, string $recherche, string $premierMot): Collection
    {
        $rangs = array_flip(array_column(Ciqual::chercher($recherche, PHP_INT_MAX), 'code'));
        $rang = fn (array $ligne): int => $ligne['officiel'] === null
            ? (preg_match('/^'.preg_quote(rtrim($premierMot, 'sx'), '/').'/', $ligne['cle']) === 1 ? -2 : -1)
            : ($rangs[$ligne['officiel']['code']] ?? PHP_INT_MAX);

        return $lignes->sort(fn (array $a, array $b): int => $rang($a) <=> $rang($b) ?: $a['cle'] <=> $b['cle']);
    }

    /**
     * Par nom sans tenir compte des accents, ou par valeur : les valeurs inconnues
     * restent à la fin dans les deux sens, et le nom départage les égalités.
     *
     * @param  Collection<int, Ligne>  $lignes
     * @return Collection<int, Ligne>
     */
    private static function trier(Collection $lignes, string $tri, bool $decroissant): Collection
    {
        $sens = $decroissant ? -1 : 1;

        return $lignes->sort(fn (array $a, array $b): int => $tri === 'label'
            ? $sens * ($a['cle'] <=> $b['cle'])
            : (($a[$tri] === null) <=> ($b[$tri] === null)
                ?: $sens * ((float) $a[$tri] <=> (float) $b[$tri])
                ?: $a['cle'] <=> $b['cle']));
    }

    /**
     * @param  Aliment  $aliment
     */
    private static function entreeOfficielle(array $aliment): ReferenceFood
    {
        return (new ReferenceFood)->forceFill([
            'id' => -(int) $aliment['code'],
            'label' => $aliment['nom'],
            'kcal_per_100' => $aliment['kcal'],
            'protein_per_100' => $aliment['proteines'],
            'carb_per_100' => $aliment['glucides'],
            'fat_per_100' => $aliment['lipides'],
            'fiber_per_100' => $aliment['fibres'],
        ]);
    }

    private static function simplifier(string $texte): string
    {
        return Str::lower(Str::ascii($texte));
    }
}
