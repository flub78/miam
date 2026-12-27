<?php

namespace App\Services;

use App\Enums\TypeHistorique;
use App\Exceptions\FichierRefuse;
use App\Exceptions\LigneRefusee;
use App\Models\BodyMeasurement;
use App\Models\ImportBatch;
use App\Models\Meal;
use App\Models\ReferenceFood;
use App\Models\User;
use App\Models\WeighIn;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Import d'un historique au format `pdp` (FR-56 à FR-58), déclenché par
 * l'utilisateur pour son compte.
 *
 * Le type est reconnu aux en-têtes. Une ligne invalide est rejetée avec son
 * motif sans arrêter les autres ; une ligne identique à une donnée présente est
 * ignorée. Deux lignes identiques dans un même fichier sont deux saisies
 * distinctes : seules les occurrences qui manquent sont ajoutées.
 */
final class ImportHistorique
{
    public const LIGNES_MAX = 10000;

    /**
     * Le format ne donne pas l'heure des repas : heure usuelle de chaque moment.
     *
     * @var array<string, string>
     */
    private const HEURES = [
        'petit-déjeuner' => '08:00',
        'déjeuner' => '12:30',
        'collation' => '16:00',
        'goûter' => '16:30',
        'apéro' => '19:00',
        'dîner' => '20:00',
        'dessert' => '20:30',
    ];

    private const HEURE_PAR_DEFAUT = '12:00';

    /**
     * La dernière ligne convertie a-t-elle une valeur arrondie ?
     */
    private bool $arrondi = false;

    /**
     * @throws FichierRefuse si le fichier entier est inexploitable ; rien n'est alors importé
     */
    public static function importer(User $utilisateur, string $contenu, string $nomFichier): ImportBatch
    {
        $lecteur = new LecteurCsv($contenu);
        $type = self::reconnaitre($lecteur->entetes);

        return DB::transaction(fn (): ImportBatch => (new self)->executer($utilisateur, $lecteur, $type, $nomFichier));
    }

    /**
     * @param  list<string>  $entetes
     */
    private static function reconnaitre(array $entetes): TypeHistorique
    {
        $type = TypeHistorique::depuisEntetes($entetes);
        $attendus = 'La première ligne doit être '.implode(' ; ', array_map(
            fn (TypeHistorique $possible): string => '« '.implode(',', $possible->colonnes()).' » ('.mb_strtolower($possible->libelle()).')',
            TypeHistorique::cases(),
        )).'.';

        $melanges = array_filter(TypeHistorique::cases(), fn (TypeHistorique $possible): bool => in_array($possible->colonnes()[1], $entetes, true));

        if (count($melanges) > 1) {
            throw new FichierRefuse('Ce fichier mélange plusieurs types de données : '.implode(', ', array_map(fn (TypeHistorique $possible): string => mb_strtolower($possible->libelle()), $melanges)).'. Faites un fichier par type, chacun avec ses dates. '.$attendus);
        }

        if ($type === null) {
            throw new FichierRefuse('Colonnes non reconnues. '.$attendus);
        }

        if (count(array_unique($entetes)) !== count($entetes)) {
            throw new FichierRefuse('Une colonne figure deux fois dans la première ligne. '.$attendus);
        }

        $inconnues = array_diff($entetes, $type->colonnes());

        if ($inconnues !== []) {
            throw new FichierRefuse('Miam ne sait pas importer : « '.implode(' », « ', $inconnues).' ». Retirez ces colonnes du fichier, leurs données seraient perdues. '.$attendus);
        }

        return $type;
    }

    private function executer(User $utilisateur, LecteurCsv $lecteur, TypeHistorique $type, string $nomFichier): ImportBatch
    {
        $rapport = new ImportBatch(['kind' => $type, 'source_filename' => mb_substr($nomFichier, 0, 255)]);
        $rapport->user_id = $utilisateur->id;
        $rapport->save();

        $presentes = $this->presentes($utilisateur, $type);
        $avecPesee = $this->massesGrassesDesPesees($utilisateur, $type);
        $total = $importees = $ignorees = $rejetees = $arrondies = 0;

        foreach ($lecteur->lignes() as $enregistrement) {
            if (++$total > self::LIGNES_MAX) {
                throw new FichierRefuse('Le fichier dépasse '.Nombre::entier(self::LIGNES_MAX).' lignes. Découpez-le en plusieurs fichiers, chacun avec la ligne d\'en-tête.');
            }

            try {
                $modele = $this->modele($type, $this->valeurs($lecteur->entetes, $enregistrement['champs'], $enregistrement['brut']));
            } catch (LigneRefusee $refus) {
                $rejetees++;
                $rapport->rejections()->create([
                    'line_no' => $enregistrement['ligne'],
                    'raw' => mb_substr($enregistrement['brut'], 0, 2000),
                    'reason' => $refus->getMessage(),
                ]);

                continue;
            }

            $ligne = ExportHistorique::ligne($modele);

            if (self::retirer($presentes, self::cle($ligne)) || self::retirer($avecPesee, self::cle(array_slice($ligne, 0, 2)))) {
                $ignorees++;

                continue;
            }

            $modele->user_id = $utilisateur->id;
            $modele->save();
            $importees++;
            $arrondies += $this->arrondi ? 1 : 0;
        }

        $rapport->update([
            'rows_total' => $total,
            'rows_imported' => $importees,
            'rows_skipped' => $ignorees,
            'rows_rejected' => $rejetees,
            'rows_rounded' => $arrondies,
        ]);

        return $rapport;
    }

    /**
     * Données déjà enregistrées, telles que l'export les écrit : clé naturelle =>
     * nombre d'occurrences. Sans les masses grasses des pesées, comparées à part.
     *
     * @return array<string, int>
     */
    private function presentes(User $utilisateur, TypeHistorique $type): array
    {
        $mesure = $type->mesure();
        $lignes = $mesure === null ? ExportHistorique::lignes($utilisateur, $type) : Mensurations::saisies($utilisateur, $mesure)->map(ExportHistorique::ligneMesure(...));

        return $lignes->countBy(self::cle(...))->all();
    }

    /**
     * Masses grasses déjà saisies avec une pesée, reconnues à la date et à la
     * valeur seules : la note de la pesée n'est pas celle de la mesure.
     *
     * @return array<string, int>
     */
    private function massesGrassesDesPesees(User $utilisateur, TypeHistorique $type): array
    {
        return $type !== TypeHistorique::MassesGrasses ? [] : Mensurations::massesGrassesDesPesees($utilisateur)
            ->countBy(fn (array $mesure): string => self::cle([$mesure['date'], $mesure['valeur']]))
            ->all();
    }

    /**
     * Retire une occurrence d'une donnée présente ; faux s'il n'en reste pas.
     *
     * @param  array<string, int>  $presentes
     */
    private static function retirer(array &$presentes, string $cle): bool
    {
        if (($presentes[$cle] ?? 0) === 0) {
            return false;
        }

        $presentes[$cle]--;

        return true;
    }

    /**
     * Clé naturelle d'une donnée (FR-58) : les seules colonnes du format, aux
     * majuscules et aux espaces près.
     *
     * @param  list<string|int|null>  $ligne
     */
    private static function cle(array $ligne): string
    {
        return implode("\x1F", array_map(fn (string|int|null $valeur): string => ReferenceFood::normaliser((string) $valeur), $ligne));
    }

    /**
     * @param  list<string>  $entetes
     * @param  list<string>  $champs
     * @return array<string, string>
     */
    private function valeurs(array $entetes, array $champs, string $brut): array
    {
        if (count($champs) === count($entetes)) {
            return array_combine($entetes, $champs);
        }

        throw new LigneRefusee(sprintf(
            '%d colonnes au lieu de %d. %s',
            count($champs),
            count($entetes),
            str_contains($brut, "\n")
                ? 'Un guillemet ouvert n\'est sans doute pas refermé.'
                : 'Mettez entre guillemets les textes qui contiennent une virgule ou un point-virgule.',
        ));
    }

    /**
     * @param  array<string, string>  $valeurs
     */
    private function modele(TypeHistorique $type, array $valeurs): WeighIn|Meal|BodyMeasurement
    {
        $this->arrondi = false;
        $date = $this->date($valeurs['date']);

        if ($type === TypeHistorique::Pesees) {
            return new WeighIn([
                'measured_on' => $date->toDateString(),
                'weight_kg' => $this->nombre($valeurs['weight_kg'], 'poids (weight_kg)', 20, 400, 1),
                'note' => $this->texte($valeurs['notes'] ?? '', 'note (notes)', 500),
            ]);
        }

        $mesure = $type->mesure();

        if ($mesure !== null) {
            $colonne = $type->colonnes()[1];

            return new BodyMeasurement([
                'kind' => $mesure,
                'measured_on' => $date->toDateString(),
                'value' => $this->nombre($valeurs[$colonne], mb_strtolower($mesure->libelle())." ({$colonne})", $mesure->minimum(), $mesure->maximum(), 1),
                'note' => $this->texte($valeurs['notes'] ?? '', 'note (notes)', 500),
            ]);
        }

        $moment = $this->texte($valeurs['meal'], 'moment (meal)', 40)
            ?? throw new LigneRefusee('Moment (meal) manquant. Indiquez par exemple « déjeuner » ou « dîner ».');

        return new Meal([
            'eaten_at' => $date->setTimeFromTimeString(self::heure($moment)),
            'moment' => self::momentConnu($moment) ?? $moment,
            'description' => $this->texte($valeurs['description'] ?? '', 'description', 1000),
            'estimated_kcal' => (int) $this->nombre($valeurs['calories_est'], 'calories (calories_est)', 0, 10000, 0),
            'protein_g' => ($valeurs['protein_g'] ?? '') === '' ? null : $this->nombre($valeurs['protein_g'], 'protéines (protein_g)', 0, 1000, 1),
            'note' => $this->texte($valeurs['notes'] ?? '', 'note (notes)', 1000),
        ]);
    }

    private function date(string $valeur): CarbonImmutable
    {
        if ($valeur === '') {
            throw new LigneRefusee('Date manquante. Ajoutez-la au format AAAA-MM-JJ, par exemple 2026-08-31.');
        }

        if (preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $valeur, $parties) !== 1 || ! checkdate((int) $parties[2], (int) $parties[3], (int) $parties[1])) {
            throw new LigneRefusee('Date « '.mb_substr($valeur, 0, 40).' » invalide. Écrivez-la au format AAAA-MM-JJ, par exemple 2026-08-31.');
        }

        $date = CarbonImmutable::parse($valeur);

        if ($date->isAfter(CarbonImmutable::today())) {
            throw new LigneRefusee("Date « {$valeur} » dans le futur. Corrigez-la.");
        }

        return $date;
    }

    private function nombre(string $valeur, string $libelle, int $minimum, int $maximum, int $decimales): float
    {
        if ($valeur === '') {
            throw new LigneRefusee("Valeur manquante : {$libelle}. Ajoutez un nombre entre {$minimum} et {$maximum}.");
        }

        $nombre = str_replace(',', '.', $valeur);

        if (preg_match('/^\d+(\.\d+)?$/', $nombre) !== 1 || (float) $nombre < $minimum || (float) $nombre > $maximum) {
            throw new LigneRefusee('Valeur « '.mb_substr($valeur, 0, 40)." » invalide : {$libelle}. Attendu : un nombre entre {$minimum} et {$maximum}, sans unité.");
        }

        $arrondi = round((float) $nombre, $decimales);
        $this->arrondi = $this->arrondi || abs($arrondi - (float) $nombre) > 0.00001;

        return $arrondi;
    }

    private function texte(string $valeur, string $libelle, int $maximum): ?string
    {
        if (mb_strlen($valeur) > $maximum) {
            throw new LigneRefusee('Texte trop long : '.$libelle.', '.mb_strlen($valeur)." caractères pour {$maximum} au plus. Raccourcissez-le.");
        }

        return $valeur === '' ? null : $valeur;
    }

    /**
     * Moment proposé par Miam correspondant au texte, aux majuscules près.
     */
    private static function momentConnu(string $moment): ?string
    {
        return collect(Meal::MOMENTS)->first(fn (string $connu): bool => ReferenceFood::normaliser($connu) === ReferenceFood::normaliser($moment));
    }

    /**
     * Heure écrite dans le moment (« collation 17h00 »), sinon heure usuelle.
     */
    private static function heure(string $moment): string
    {
        if (preg_match('/\b([01]?\d|2[0-3])\s?h\s?([0-5]\d)?\b/iu', $moment, $parties) === 1) {
            return sprintf('%02d:%02d', (int) $parties[1], (int) ($parties[2] ?? 0));
        }

        return self::HEURES[ReferenceFood::normaliser($moment)] ?? self::HEURE_PAR_DEFAUT;
    }
}
