<?php

namespace App\Services;

use App\Enums\Nutriment;
use App\Models\Meal;
use App\Models\MealItem;
use App\Models\ReferenceFood;
use App\Models\User;
use Illuminate\Support\Collection;
use RuntimeException;

/**
 * Un nutriment estimé pour un repas enregistré sans lui (FR-72), d'après ses
 * aliments ou, à défaut, sa description (« riz blanc (~150g), poire (1) »).
 * Chaque nutriment est jugé à part : un aliment peut être connu pour l'un et pas
 * pour l'autre.
 *
 * Chaque aliment est cherché dans la table de référence de l'utilisateur, puis
 * dans {@see Ciqual}. Les calories notées servent de garde-fou : si les aliments
 * reconnus les dépassent, l'estimation est réduite d'autant ; s'ils en couvrent
 * moins de {@see self::PART_RECONNUE}, le repas reste sans valeur. Une
 * estimation n'est jamais enregistrée : elle suit les corrections de la table.
 *
 * @phpstan-type Valeurs array{nom: string, officiel: bool, kcal_100: ?float, grammes_100: ?float, kcal_unite: ?float, grammes_unite: ?float}
 * @phpstan-type Apport array{kcal: float, grammes: float}
 */
final class NutrientEstimator
{
    /**
     * Part des calories du repas à reconnaître pour l'estimer.
     */
    public const PART_RECONNUE = 0.5;

    /**
     * Valeur supposée des aliments non reconnus, en g par kcal. Protéines : 16 % de
     * l'énergie, un ordre de grandeur de l'alimentation courante. Glucides et lipides :
     * 47 % et 34 % de l'énergie, moyenne des adultes de l'étude INCA 3 (Anses, 2017, § 5.2).
     * Les fibres n'en ont pas, trop variables d'un aliment à l'autre : un aliment non
     * reconnu laisse alors le repas inconnu.
     */
    public const DENSITES = [
        Nutriment::Proteines->value => 0.04,
        Nutriment::Glucides->value => 0.47 / 4,
        Nutriment::Lipides->value => 0.34 / 9,
    ];

    /**
     * Grammes ou millilitres par unité de mesure écrite dans une description.
     */
    private const MESURES = ['kg' => 1000, 'g' => 1, 'gr' => 1, 'l' => 1000, 'cl' => 10, 'ml' => 1, ...MealItem::CUILLERES];

    private const NOMBRE = '(\d+(?:\.\d+)?(?:\s*\/\s*\d+)?)';

    /**
     * Mots qui comptent ou découpent un aliment sans le nommer.
     */
    private const PORTIONS = '/^(?:(?:demie?s?|petite?s?|grande?s?|moyen(?:ne)?s?|parts?|portions?|verres?|tranches?|morceaux?|filets?|boules?|bols?|assiettes?)[\s-]+(?:(?:de|du|des)\s+|d[\'’])?)+/iu';

    /**
     * @var array<string, ReferenceFood> par libellé normalisé
     */
    private readonly array $parLibelle;

    /**
     * @var list<array{valeurs: Valeurs, mots: list<string>, tete: list<string>}>
     */
    private readonly array $index;

    /**
     * @var array<string, ?Valeurs>
     */
    private array $dejaCherches = [];

    /**
     * @param  Collection<int, ReferenceFood>  $table  table de référence de l'utilisateur
     */
    public function __construct(Collection $table, private readonly Nutriment $nutriment = Nutriment::Proteines)
    {
        $this->parLibelle = $table->keyBy('normalized_label')->all();
        $index = [];

        foreach ($table as $entree) {
            $valeurs = $this->valeursDe($entree);

            if ($valeurs !== null) {
                $index[] = [
                    'valeurs' => $valeurs,
                    'mots' => Ciqual::mots($entree->label),
                    'tete' => Ciqual::mots((string) preg_replace('/\(.*?\)|,.*$/u', '', $entree->label)),
                ];
            }
        }

        $this->index = $index;
    }

    public static function pourUtilisateur(User $utilisateur, Nutriment $nutriment = Nutriment::Proteines): self
    {
        return new self(ReferenceFood::query()->withoutGlobalScope('utilisateur_courant')->where('user_id', $utilisateur->id)->get(), $nutriment);
    }

    /**
     * Grammes estimés, `null` si trop peu d'aliments sont reconnus.
     */
    public function estimer(Meal $repas): ?float
    {
        if ($repas->items->isNotEmpty()) {
            return $this->total(array_values($repas->items->map($this->ligne(...))->all()), (int) $repas->items->sum('kcal'));
        }

        return $this->total(array_map($this->morceau(...), self::morceaux((string) $repas->description)), $repas->estimated_kcal);
    }

    /**
     * Valeur proposée pour un aliment saisi, en grammes pour 100 g / 100 ml,
     * ou par cuillère, pièce ou portion, et l'aliment dont elle vient ; `null` si aucun
     * n'est assez proche dans cette unité.
     *
     * @return ?array{valeur: float, nom: string, officiel: bool, exact: bool} `exact` : même nom, et non un nom approchant
     */
    public function proposer(string $libelle, string $unite): ?array
    {
        $cle = ReferenceFood::normaliser($libelle);
        $volume = MealItem::CUILLERES[$unite] ?? null;
        $pour100 = $volume !== null || in_array($unite, MealItem::UNITES_POUR_100, true);
        $entree = $this->parLibelle[$cle] ?? null;
        $connue = $entree?->valeur($unite, $this->nutriment->value);

        if ($entree !== null && $connue !== null) {
            return ['valeur' => $connue, 'nom' => $entree->label, 'officiel' => false, 'exact' => true];
        }

        $valeurs = $cle === '' ? null : $this->valeurs($libelle, $pour100);
        $valeur = $valeurs[$pour100 ? 'grammes_100' : 'grammes_unite'] ?? null;

        return $valeurs === null || $valeur === null ? null : [
            'valeur' => $volume === null ? $valeur : $valeur * $volume / 100,
            'nom' => $valeurs['nom'],
            'officiel' => $valeurs['officiel'],
            'exact' => ReferenceFood::normaliser($valeurs['nom']) === $cle,
        ];
    }

    /**
     * @param  list<?Apport>  $apports  `null` pour un aliment non reconnu
     */
    private function total(array $apports, int $kcalDuRepas): ?float
    {
        $reconnus = array_filter($apports);
        $kcal = array_sum(array_column($reconnus, 'kcal'));
        $grammes = array_sum(array_column($reconnus, 'grammes'));

        if ($reconnus === [] || $kcal < self::PART_RECONNUE * $kcalDuRepas) {
            return null;
        }

        if ($kcal > $kcalDuRepas) {
            return round($grammes * $kcalDuRepas / $kcal, 1);
        }

        $reste = count($reconnus) < count($apports) ? $kcalDuRepas - $kcal : 0;

        $densite = self::DENSITES[$this->nutriment->value] ?? null;

        if ($reste > 0 && $densite === null) {
            return null;
        }

        return round($grammes + $reste * (float) $densite, 1);
    }

    /**
     * Apport d'une ligne de repas : sa valeur si elle l'a, sinon celle de
     * la table pour sa quantité, sinon déduites de ses calories.
     *
     * @return ?Apport
     */
    private function ligne(MealItem $ligne): ?array
    {
        $kcal = (float) $ligne->kcal;

        $notes = $ligne->getAttribute($this->nutriment->champ());

        if ($notes !== null) {
            return ['kcal' => $kcal, 'grammes' => (float) $notes];
        }

        $enGrammes = in_array($ligne->unit, MealItem::UNITES_POUR_100, true) || isset(MealItem::CUILLERES[(string) $ligne->unit]);
        $entree = $this->parLibelle[ReferenceFood::normaliser($ligne->label)] ?? null;
        $reference = $entree?->valeur((string) $ligne->unit, $this->nutriment->value);

        if ($reference !== null && $ligne->aUneQuantitePrecise()) {
            return ['kcal' => $kcal, 'grammes' => MealItem::grammes($reference, (float) $ligne->quantity, (string) $ligne->unit)];
        }

        $valeurs = $this->valeurs($ligne->label, $enGrammes);

        return $valeurs === null ? null : self::depuisCalories($valeurs, $kcal);
    }

    /**
     * Aliments d'une description. Ni une virgule décimale ni celles d'une
     * parenthèse ne séparent, sauf si la parenthèse détaille un plat avec les
     * quantités de chaque ingrédient : ils remplacent alors le plat.
     *
     * @return list<string>
     */
    private static function morceaux(string $description): array
    {
        $texte = (string) preg_replace('/(\d),(\d)/u', '$1.$2', $description);
        $morceaux = [];

        foreach (self::decouper($texte) as $morceau) {
            $details = preg_match('/\((.*)\)/u', $morceau, $trouve) === 1 ? self::decouper($trouve[1]) : [];
            $quantifies = array_filter($details, fn (string $detail): bool => self::grammes($detail) !== null);
            array_push($morceaux, ...(count($quantifies) >= 2 ? $details : [$morceau]));
        }

        return $morceaux;
    }

    /**
     * @return list<string>
     */
    private static function decouper(string $texte): array
    {
        $morceaux = preg_split('/(?:[,;\n]|(?<=\))\s*\+)(?![^(]*\))/u', $texte) ?: [];

        return array_values(array_filter(array_map(trim(...), $morceaux), fn (string $morceau): bool => preg_match('/\p{L}{2}/u', $morceau) === 1));
    }

    /**
     * Apport d'un aliment décrit en texte libre : d'après ses calories si elles
     * sont écrites, sinon sa masse ou son volume, sinon son nombre.
     *
     * @return ?Apport
     */
    private function morceau(string $morceau): ?array
    {
        $grammes = self::grammes($morceau);
        $valeurs = $this->valeurs(self::nom($morceau), $grammes !== null);

        if ($valeurs === null) {
            return null;
        }

        if (preg_match('/(\d+(?:\.\d+)?)\s*kcal(?!\s*\/)/iu', $morceau, $trouve) === 1) {
            return self::depuisCalories($valeurs, (float) $trouve[1]);
        }

        if ($grammes !== null) {
            return $valeurs['kcal_100'] === null ? null : ['kcal' => $valeurs['kcal_100'] * $grammes / 100, 'grammes' => (float) $valeurs['grammes_100'] * $grammes / 100];
        }

        if ($valeurs['kcal_unite'] !== null) {
            $nombre = preg_match('/'.self::NOMBRE.'(?!\s*%)/u', $morceau, $trouve) === 1 ? self::nombre($trouve[1]) : 1.0;

            return ['kcal' => $valeurs['kcal_unite'] * $nombre, 'grammes' => (float) $valeurs['grammes_unite'] * $nombre];
        }

        // thé, café, eau : sans calories, leur quantité n'importe pas
        return $valeurs['kcal_100'] !== null && $valeurs['kcal_100'] < 5 ? ['kcal' => 0.0, 'grammes' => 0.0] : null;
    }

    /**
     * Masse ou volume écrit dans le texte, en grammes ou millilitres.
     */
    private static function grammes(string $texte): ?float
    {
        $texte = MealItem::abregerLesCuilleres($texte);
        $unites = implode('|', array_keys(self::MESURES));

        // la masse prime sur le volume ou la cuillerée : « 1 cc (~7g) »
        foreach (['kg|gr|g', $unites] as $admises) {
            if (preg_match('/'.self::NOMBRE.'\s*('.$admises.')(?!\p{L})/iu', $texte, $trouve) === 1) {
                return self::nombre($trouve[1]) * self::MESURES[mb_strtolower($trouve[2])];
            }
        }

        return null;
    }

    private static function nombre(string $texte): float
    {
        [$numerateur, $denominateur] = array_map(floatval(...), explode('/', $texte)) + [1 => 1.0];

        return $denominateur > 0 ? $numerateur / $denominateur : 0.0;
    }

    /**
     * Nom de l'aliment, sans parenthèse, quantité ni mot de portion.
     */
    private static function nom(string $morceau): string
    {
        $nom = (string) preg_replace(['/\(.*\)|\+.*$/u', '/~?'.self::NOMBRE.'\s*(?:(?:kcal|kg|gr|g|ml|cl|l|cs|cc|cm|c\.?\s*à\s*\p{L}+)(?!\p{L})\.?|°)?(?!\s*%)/iu'], ' ', $morceau);

        return trim((string) preg_replace(self::PORTIONS, '', trim($nom, " \t-~/.:")));
    }

    /**
     * @param  Valeurs  $valeurs
     * @return ?Apport
     */
    private static function depuisCalories(array $valeurs, float $kcal): ?array
    {
        foreach (['100', 'unite'] as $base) {
            if ($valeurs['kcal_'.$base] > 0) {
                return ['kcal' => $kcal, 'grammes' => $kcal * (float) $valeurs['grammes_'.$base] / $valeurs['kcal_'.$base]];
            }
        }

        return null;
    }

    /**
     * Valeurs de l'aliment le plus proche de ce nom, de préférence exprimées
     * dans la base voulue (pour 100 g, ou par pièce).
     *
     * @return ?Valeurs
     */
    private function valeurs(string $nom, bool $pour100): ?array
    {
        $cle = ReferenceFood::normaliser($nom).($pour100 ? '|100' : '|unite');

        return array_key_exists($cle, $this->dejaCherches)
            ? $this->dejaCherches[$cle]
            : $this->dejaCherches[$cle] = $this->chercher($nom, $pour100 ? 'kcal_100' : 'kcal_unite');
    }

    /**
     * @param  'kcal_100'|'kcal_unite'  $base
     * @return ?Valeurs
     */
    private function chercher(string $nom, string $base): ?array
    {
        $exacte = $this->parLibelle[ReferenceFood::normaliser($nom)] ?? null;
        $secours = null;

        if ($exacte !== null) {
            $secours = $this->valeursDe($exacte);

            if ($secours !== null && $secours[$base] !== null) {
                return $secours;
            }
        }

        // « comté/gruyère » : l'un ou l'autre
        foreach (array_unique([$nom, ...explode('/', $nom)]) as $essai) {
            $valeurs = $this->dansLaTable($essai, $base);

            if ($valeurs !== null && $valeurs[$base] !== null) {
                return $valeurs;
            }

            $secours ??= $valeurs ?? $this->officiel($essai);
        }

        // « fromage de brebis fermier » : à défaut, l'aliment moyen que nomme le premier mot
        return $secours ?? $this->officiel(explode(' ', $nom)[0], moyenSeulement: true);
    }

    /**
     * Entrée de la table qui commence par le même mot, et dont le nom contient
     * tous les mots cherchés ou l'inverse ; la plus proche, dans la base voulue
     * d'abord.
     *
     * @param  'kcal_100'|'kcal_unite'  $base
     * @return ?Valeurs
     */
    private function dansLaTable(string $nom, string $base): ?array
    {
        $mots = Ciqual::mots($nom);
        $meilleures = null;
        $moindreEcart = INF;

        foreach ($this->index as $entree) {
            $manquants = count(array_diff($mots, $entree['mots']));
            $enTrop = count(array_diff($entree['tete'], $mots));

            if ($mots === [] || ($entree['tete'][0] ?? null) !== $mots[0] || ($manquants > 0 && $enTrop > 0)) {
                continue;
            }

            $ecart = 3 * $manquants + 2 * $enTrop + 0.2 * count(array_diff($entree['mots'], $mots)) + ($entree['valeurs'][$base] === null ? 100 : 0);

            if ($ecart < $moindreEcart) {
                [$meilleures, $moindreEcart] = [$entree['valeurs'], $ecart];
            }
        }

        return $meilleures;
    }

    /**
     * Valeurs d'une entrée ; une base sans calories ou sans ce nutriment est ignorée,
     * et l'entrée avec elle si c'est le cas des deux.
     *
     * @return ?Valeurs
     */
    private function valeursDe(ReferenceFood $entree): ?array
    {
        $grammesPour100 = $entree->getAttribute($this->nutriment->pour100());
        $grammesParUnite = $entree->getAttribute($this->nutriment->parPortion());
        $pour100 = $entree->kcal_per_100 !== null && $grammesPour100 !== null;
        $parUnite = $entree->kcal_per_unit !== null && $grammesParUnite !== null;

        return ! $pour100 && ! $parUnite ? null : [
            'nom' => $entree->label,
            'officiel' => false,
            'kcal_100' => $pour100 ? (float) $entree->kcal_per_100 : null,
            'grammes_100' => $pour100 ? (float) $grammesPour100 : null,
            'kcal_unite' => $parUnite ? (float) $entree->kcal_per_unit : null,
            'grammes_unite' => $parUnite ? (float) $grammesParUnite : null,
        ];
    }

    /**
     * Valeurs de la table officielle. Illisible, elle est signalée dans le
     * journal sans empêcher l'affichage de la page.
     *
     * @return ?Valeurs
     */
    private function officiel(string $nom, bool $moyenSeulement = false): ?array
    {
        try {
            $aliment = Ciqual::plusProche($nom);
        } catch (RuntimeException $erreur) {
            report($erreur);

            return null;
        }

        $grammes = $aliment[$this->nutriment->cleOfficielle()] ?? null;

        if ($aliment === null || $grammes === null || ($moyenSeulement && ! str_contains($aliment['nom'], 'aliment moyen'))) {
            return null;
        }

        return ['nom' => Ciqual::nomEnregistrable($aliment), 'officiel' => true, 'kcal_100' => $aliment['kcal'], 'grammes_100' => $grammes, 'kcal_unite' => null, 'grammes_unite' => null];
    }
}
