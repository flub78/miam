<?php

namespace App\Services;

use App\Models\ReferenceFood;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Table de référence initiale (FR-27), lue dans `database/data/calories_reference.md`
 * (repris du projet `pdp`) : deux tableaux Markdown, « Par 100 g / 100 ml »
 * (aliment | kcal/100g | protéines) et « Par pièce / portion fixe » (aliment | portion | kcal | protéines).
 * Un aliment présent dans les deux tableaux donne une seule entrée portant les
 * deux valeurs.
 *
 * Glucides, lipides et fibres viennent de la table officielle quand la
 * correspondance est sûre ({@see CompletionNutriments}).
 *
 * L'amorçage est idempotent : un libellé déjà présent chez l'utilisateur, même
 * corrigé par lui, n'est ni dupliqué ni écrasé.
 */
final class InitialReferenceFoods
{
    public const FICHIER = 'data/calories_reference.md';

    /**
     * @return list<array{label: string, kcal_per_100: ?float, protein_per_100: ?float, kcal_per_unit: ?float, protein_per_unit: ?float, unit_label: ?string}>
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
            [$kcal, $proteines] = array_map(fn (string $cellule): string => str_replace(',', '.', $cellule), array_slice($cellules, -2) + ['', '']);

            if (! is_numeric($kcal) || ! is_numeric($proteines)) {
                continue; // en-tête ou séparateur
            }

            $cle = ReferenceFood::normaliser($cellules[0]);
            $entrees[$cle] ??= ['label' => $cellules[0], 'kcal_per_100' => null, 'protein_per_100' => null, 'kcal_per_unit' => null, 'protein_per_unit' => null, 'unit_label' => null];

            if ($section === 'cent') {
                $entrees[$cle]['kcal_per_100'] = (float) $kcal;
                $entrees[$cle]['protein_per_100'] = (float) $proteines;
            } else {
                $entrees[$cle]['kcal_per_unit'] = (float) $kcal;
                $entrees[$cle]['protein_per_unit'] = (float) $proteines;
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
            $nutriments = CompletionNutriments::valeurs($entree['label'], $entree['kcal_per_100'], $entree['protein_per_100']);
            $lignes[] = $entree + $nutriments + ['normalized_label' => $cle, 'user_id' => $utilisateur->id, 'created_at' => $maintenant, 'updated_at' => $maintenant];
        }

        DB::transaction(function () use ($lignes): void {
            foreach (array_chunk($lignes, 100) as $paquet) {
                ReferenceFood::withoutGlobalScopes()->insert($paquet);
            }
        });

        return count($lignes);
    }

    /**
     * Renseigne les protéines inconnues des aliments initiaux déjà présents,
     * dans tous les comptes (FR-70). Une valeur par portion n'est reprise que
     * pour la même portion ; aucune valeur saisie n'est remplacée.
     */
    public static function completerLesProteines(): void
    {
        if (! DB::table('reference_foods')->exists()) {
            return;
        }

        DB::transaction(function (): void {
            foreach (self::entrees() as $entree) {
                $aliments = fn () => DB::table('reference_foods')->where('normalized_label', ReferenceFood::normaliser($entree['label']));

                if ($entree['protein_per_100'] !== null) {
                    $aliments()->whereNotNull('kcal_per_100')->whereNull('protein_per_100')->update(['protein_per_100' => $entree['protein_per_100']]);
                }

                if ($entree['protein_per_unit'] !== null) {
                    $aliments()->where('unit_label', $entree['unit_label'])->whereNull('protein_per_unit')->update(['protein_per_unit' => $entree['protein_per_unit']]);
                }
            }
        });
    }
}
