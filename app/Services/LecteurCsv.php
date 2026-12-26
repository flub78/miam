<?php

namespace App\Services;

use App\Exceptions\FichierRefuse;
use Generator;

/**
 * Lecture tolérante d'un CSV : virgule ou point-virgule, UTF-8 ou Windows-1252
 * (tableurs), champs sur plusieurs lignes. Donne pour chaque enregistrement son
 * numéro de ligne dans le fichier et son texte d'origine.
 */
final class LecteurCsv
{
    private readonly string $contenu;

    private readonly string $separateur;

    /** @var list<string> */
    public readonly array $entetes;

    public function __construct(string $contenu)
    {
        if (str_contains($contenu, "\0")) {
            throw new FichierRefuse('Ce fichier n\'est pas un texte CSV. Depuis un tableur, enregistrez-le au format « CSV UTF-8 ».');
        }

        if (! mb_check_encoding($contenu, 'UTF-8')) {
            $contenu = mb_convert_encoding($contenu, 'UTF-8', 'Windows-1252');
        }

        $this->contenu = str_replace(["\r\n", "\r"], "\n", (string) preg_replace('/^\xEF\xBB\xBF/', '', $contenu));
        $premiere = strtok($this->contenu, "\n");
        $this->separateur = $premiere !== false && str_contains($premiere, ';') && ! str_contains($premiere, ',') ? ';' : ',';

        $entetes = [];
        foreach ($this->enregistrements() as $enregistrement) {
            $entetes = array_map(fn (string $entete): string => mb_strtolower($entete), $enregistrement['champs']);
            break;
        }

        if ($entetes === []) {
            throw new FichierRefuse('Le fichier est vide.');
        }

        $this->entetes = $entetes;
    }

    /**
     * Lignes de données, sans l'en-tête ni les lignes vides.
     *
     * @return Generator<int, array{ligne: int, brut: string, champs: list<string>}>
     */
    public function lignes(): Generator
    {
        $entete = true;

        foreach ($this->enregistrements() as $enregistrement) {
            if (! $entete) {
                yield $enregistrement;
            }

            $entete = false;
        }
    }

    /**
     * @return Generator<int, array{ligne: int, brut: string, champs: list<string>}>
     */
    private function enregistrements(): Generator
    {
        $flux = fopen('php://temp', 'r+');

        if ($flux === false) {
            throw new FichierRefuse('Lecture du fichier impossible sur le serveur. Réessayez.');
        }

        try {
            fwrite($flux, $this->contenu);
            rewind($flux);
            $ligne = 1;
            $debut = 0;

            while (($champs = fgetcsv($flux, null, $this->separateur, '"', '')) !== false) {
                $fin = (int) ftell($flux);
                $brut = substr($this->contenu, $debut, $fin - $debut);

                if (trim($brut) !== '') {
                    yield [
                        'ligne' => $ligne,
                        'brut' => rtrim($brut, "\n"),
                        'champs' => array_map(fn (?string $champ): string => trim((string) $champ), $champs),
                    ];
                }

                $ligne += substr_count($brut, "\n");
                $debut = $fin;
            }
        } finally {
            fclose($flux);
        }
    }
}
