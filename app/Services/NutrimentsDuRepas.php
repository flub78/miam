<?php

namespace App\Services;

use App\Enums\Nutriment;
use App\Models\MealItem;

/**
 * Glucides, lipides et fibres d'un repas détaillé (FR-83) : somme de ses aliments,
 * jamais enregistrée. Un aliment sans valeur est nommé, pas compté pour zéro.
 */
final class NutrimentsDuRepas
{
    /**
     * @param  iterable<MealItem|array<string, mixed>>  $lignes  lignes enregistrées, ou état du formulaire
     * @return array<value-of<Nutriment>, array{total: ?float, inconnus: list<string>}> `total` est `null` si aucun aliment n'a de valeur
     */
    public static function totaux(iterable $lignes): array
    {
        $totaux = [];

        foreach (Nutriment::deduits() as $nutriment) {
            $total = null;
            $inconnus = [];

            foreach ($lignes as $ligne) {
                $valeur = $ligne[$nutriment->champ()] ?? null;

                if (is_numeric($valeur)) {
                    $total = round((float) $total + (float) $valeur, 1);
                } else {
                    $inconnus[] = filled($ligne['label'] ?? null) ? (string) $ligne['label'] : 'aliment sans nom';
                }
            }

            $totaux[$nutriment->value] = ['total' => $total, 'inconnus' => $inconnus];
        }

        return $totaux;
    }

    /**
     * Les totaux sur une ligne : « Glucides 45 g · Lipides 12 g · Fibres ≥ 3 g »,
     * « ≥ » quand un aliment manque ; `null` si tout est inconnu.
     *
     * @param  iterable<MealItem|array<string, mixed>>  $lignes
     */
    public static function resume(iterable $lignes): ?string
    {
        $parties = [];

        foreach (self::totaux($lignes) as $nutriment => ['total' => $total, 'inconnus' => $inconnus]) {
            if ($total !== null) {
                $parties[] = Nutriment::from($nutriment)->libelle().($inconnus === [] ? ' ' : ' ≥ ').self::grammes($total);
            }
        }

        return $parties === [] ? null : implode(' · ', $parties);
    }

    /**
     * Aliments dont une valeur manque, avec ce qui manque : « pain (fibres) ».
     *
     * @param  iterable<MealItem|array<string, mixed>>  $lignes
     * @return list<string>
     */
    public static function inconnus(iterable $lignes): array
    {
        $parAliment = [];

        foreach (self::totaux($lignes) as $nutriment => ['inconnus' => $inconnus]) {
            foreach (array_unique($inconnus) as $aliment) {
                $parAliment[$aliment][] = mb_strtolower(Nutriment::from($nutriment)->libelle());
            }
        }

        return array_map(
            fn (string|int $aliment, array $manquants): string => $aliment.' ('.implode(', ', $manquants).')',
            array_keys($parAliment),
            $parAliment,
        );
    }

    public static function grammes(float $grammes): string
    {
        return str_replace('.', ',', (string) round($grammes, 1)).' g';
    }
}
