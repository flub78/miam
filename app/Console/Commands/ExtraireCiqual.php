<?php

namespace App\Console\Commands;

use App\Services\Ciqual;
use Illuminate\Console\Command;

/**
 * Produit l'extrait de la table Ciqual lu par {@see Ciqual} (FR-71), à partir des
 * fichiers XML publiés par l'Anses. À relancer à chaque nouvelle édition.
 */
class ExtraireCiqual extends Command
{
    /**
     * Constituants exigés : énergie (règlement UE 1169/2011) et protéines N × 6,25.
     */
    private const KCAL = '328';

    private const PROTEINES = '25003';

    /**
     * Constituants facultatifs (FR-80), vides dans l'extrait s'ils sont inconnus.
     */
    private const GLUCIDES = '31000';

    private const LIPIDES = '40000';

    private const FIBRES = '34100';

    /**
     * Seuil, en grammes pour 100 g, jusqu'auquel « < 0,5 » compte pour zéro, comme
     * sur les étiquettes. Au-delà (« < 3 »), la teneur est inconnue.
     */
    private const SEUIL_NEGLIGEABLE = 0.5;

    private const GROUPE_INFANTILE = '11';

    protected $signature = 'miam:extraire-ciqual
                            {dossier : Dossier des fichiers alim_AAAA_MM_JJ.xml et compo_AAAA_MM_JJ.xml de l\'Anses}
                            {--sortie= : Fichier CSV à écrire ; par défaut, celui de l\'application}';

    protected $description = 'Extrait les calories, protéines, glucides, lipides et fibres des fichiers XML de la table Ciqual';

    public function handle(): int
    {
        $dossier = rtrim((string) $this->argument('dossier'), '/');
        $aliments = glob($dossier.'/alim_[0-9]*.xml') ?: [];
        $compositions = glob($dossier.'/compo_[0-9]*.xml') ?: [];

        if (count($aliments) !== 1 || count($compositions) !== 1) {
            $this->error("Le dossier {$dossier} doit contenir un seul fichier alim_AAAA_MM_JJ.xml et un seul compo_AAAA_MM_JJ.xml. Téléchargez-les depuis https://doi.org/10.5281/zenodo.17550133.");

            return self::FAILURE;
        }

        $noms = $this->noms($aliments[0]);
        $teneurs = $this->teneurs($compositions[0]);
        $facultative = fn (int|string $code, string $constituant): string => isset($teneurs[$code][$constituant]) ? (string) round($teneurs[$code][$constituant], 1) : '';
        $lignes = [];

        foreach ($noms as $code => $nom) {
            $kcal = $teneurs[$code][self::KCAL] ?? null;
            $proteines = $teneurs[$code][self::PROTEINES] ?? null;

            if ($kcal !== null && $proteines !== null) {
                $lignes[] = [
                    (string) $code, $nom, (string) round($kcal, 1), (string) round($proteines, 1),
                    $facultative($code, self::GLUCIDES), $facultative($code, self::LIPIDES), $facultative($code, self::FIBRES),
                ];
            }
        }

        if ($lignes === []) {
            $this->error('Aucun aliment avec calories et protéines dans ces fichiers : leur format a peut-être changé. Rien n\'a été écrit.');

            return self::FAILURE;
        }

        usort($lignes, fn (array $a, array $b): int => strcmp(mb_strtolower($a[1]), mb_strtolower($b[1])));
        $sortie = $this->option('sortie') ?? database_path(Ciqual::FICHIER);
        $fichier = @fopen($sortie, 'w');

        if ($fichier === false) {
            $this->error("Impossible d'écrire {$sortie} : vérifiez le chemin et les droits.");

            return self::FAILURE;
        }

        foreach ([['code', 'nom', 'kcal_100', 'proteines_100', 'glucides_100', 'lipides_100', 'fibres_100'], ...$lignes] as $ligne) {
            fputcsv($fichier, $ligne, escape: '');
        }

        fclose($fichier);
        $this->info(sprintf('%d aliments écrits dans %s, sur %d (aliments infantiles non compris).', count($lignes), $sortie, count($noms)));

        return self::SUCCESS;
    }

    /**
     * @return array<int|string, string> code => nom français, hors aliments infantiles
     */
    private function noms(string $chemin): array
    {
        $noms = [];
        preg_match_all('#<ALIM>(.*?)</ALIM>#s', (string) file_get_contents($chemin), $blocs);

        foreach ($blocs[1] as $bloc) {
            if ($this->balise($bloc, 'alim_grp_code') !== self::GROUPE_INFANTILE) {
                $noms[$this->balise($bloc, 'alim_code')] = trim((string) preg_replace('/\s+/u', ' ', $this->balise($bloc, 'alim_nom_fr')));
            }
        }

        return $noms;
    }

    /**
     * Lecture ligne à ligne : le fichier dépasse 60 Mo.
     *
     * @return array<int|string, array<int|string, float>> code de l'aliment => code du constituant => teneur
     */
    private function teneurs(string $chemin): array
    {
        $teneurs = [];
        $aliment = $constituant = '';

        foreach (new \SplFileObject($chemin) as $ligne) {
            $ligne = (string) $ligne;

            if (str_contains($ligne, '<alim_code>')) {
                $aliment = $this->balise($ligne, 'alim_code');
            } elseif (str_contains($ligne, '<const_code>')) {
                $constituant = $this->balise($ligne, 'const_code');
            } elseif (in_array($constituant, [self::KCAL, self::PROTEINES, self::GLUCIDES, self::LIPIDES, self::FIBRES], true) && str_contains($ligne, '<teneur>')) {
                $valeur = str_replace(',', '.', $this->balise($ligne, 'teneur'));

                if (is_numeric($valeur) || $valeur === 'traces') {
                    $teneurs[$aliment][$constituant] = (float) $valeur; // « traces » : zéro
                } elseif (preg_match('/^<\s*([\d.]+)$/', $valeur, $seuil) === 1 && (float) $seuil[1] <= self::SEUIL_NEGLIGEABLE) {
                    $teneurs[$aliment][$constituant] = 0.0;
                }
            }
        }

        return $teneurs;
    }

    private function balise(string $xml, string $nom): string
    {
        return preg_match("#<{$nom}>(.*?)</{$nom}>#s", $xml, $trouve) === 1
            ? trim(html_entity_decode($trouve[1], ENT_QUOTES | ENT_XML1))
            : '';
    }
}
