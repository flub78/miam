<?php

namespace App\Services;

use App\Models\ReferenceFood;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Table de référence initiale (FR-27), lue dans `database/data/calories_reference.md`
 * (repris du projet `pdp`) : deux tableaux Markdown, « Par 100 g / 100 ml »
 * (aliment | kcal/100g) et « Par pièce / portion fixe » (aliment | portion | kcal).
 * Un aliment présent dans les deux tableaux donne une seule entrée portant les
 * deux valeurs.
 *
 * L'amorçage est idempotent : un libellé déjà présent chez l'utilisateur, même
 * corrigé par lui, n'est ni dupliqué ni écrasé.
 */
final class InitialReferenceFoods
{
    public const FICHIER = 'data/calories_reference.md';

    /**
     * @return list<array{label: string, kcal_per_100: ?float, kcal_per_unit: ?float, unit_label: ?string}>
     */
    public static function entrees(?string $chemin = null): array
    {
        $chemin ??= database_path(self::FICHIER);
        $contenu = is_readable($chemin) ? file_get_contents($chemin) : false;

        if ($contenu === false) {
            throw new RuntimeException(sprintf('Table de référence initiale introuvable ou illisible : %s.', $chemin));
        }

        $entrees = [];
        $section = null;

        foreach (preg_split('/\R/u', $contenu) ?: [] as $ligne) {
            if (str_starts_with($ligne, '## ')) {
                $section = str_contains(mb_strtolower($ligne), 'pièce') ? 'piece' : (str_contains($ligne, '100') ? 'cent' : null);

                continue;
            }

            if ($section === null || ! str_starts_with($ligne, '|')) {
                continue;
            }

            $cellules = array_map(trim(...), explode('|', trim($ligne, " \t|")));
            $kcal = str_replace(',', '.', (string) end($cellules));

            if (! is_numeric($kcal)) {
                continue; // en-tête ou séparateur
            }

            $cle = ReferenceFood::normaliser($cellules[0]);
            $entrees[$cle] ??= ['label' => $cellules[0], 'kcal_per_100' => null, 'kcal_per_unit' => null, 'unit_label' => null];

            if ($section === 'cent') {
                $entrees[$cle]['kcal_per_100'] = (float) $kcal;
            } else {
                $entrees[$cle]['kcal_per_unit'] = (float) $kcal;
                $entrees[$cle]['unit_label'] = $cellules[1] ?? null;
            }
        }

        return array_values($entrees);
    }

    /**
     * Ajoute à la table de l'utilisateur les entrées initiales qu'il n'a pas
     * encore. Retourne le nombre d'entrées ajoutées.
     */
    public static function amorcer(User $utilisateur): int
    {
        /** @var array<string, true> $existants libellés normalisés déjà présents */
        $existants = [];

        foreach (ReferenceFood::withoutGlobalScopes()->where('user_id', $utilisateur->id)->pluck('normalized_label') as $libelle) {
            $existants[$libelle] = true;
        }

        $maintenant = now();
        $lignes = [];

        foreach (self::entrees() as $entree) {
            $cle = ReferenceFood::normaliser($entree['label']);

            if (isset($existants[$cle])) {
                continue;
            }

            $existants[$cle] = true;
            $lignes[] = $entree + ['normalized_label' => $cle, 'user_id' => $utilisateur->id, 'created_at' => $maintenant, 'updated_at' => $maintenant];
        }

        DB::transaction(function () use ($lignes): void {
            foreach (array_chunk($lignes, 100) as $paquet) {
                ReferenceFood::withoutGlobalScopes()->insert($paquet);
            }
        });

        return count($lignes);
    }
}
