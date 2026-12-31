<?php

namespace App\Services;

use App\Enums\NiveauObjectif;
use App\Enums\Sex;
use App\Models\Goal;
use App\Models\Meal;
use App\Models\Profile;
use App\Models\ReferenceFood;
use App\Models\Review;
use App\Models\SuspensionPeriod;
use App\Models\WeighIn;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;

/**
 * Calculs d'un bilan périodique (FR-38 à FR-40, FR-43) : pente réelle comparée
 * au rythme visé, consommation, maintenance observée et ajustement proposé.
 *
 * Les jours de suspension sont exclus de tous les calculs, et la journée en
 * cours, incomplète, de ceux qui portent sur les repas.
 */
final class PeriodicReview
{
    /**
     * Une pente sur moins de deux semaines n'est que du bruit.
     */
    public const JOURS_MINIMUM = 14;

    /**
     * Écart de pente significatif, en kg par semaine.
     */
    public const ECART_SIGNIFICATIF = 0.15;

    /**
     * Ajustement maximal du budget en un bilan, en kcal par jour.
     */
    public const AJUSTEMENT_MAX = 150;

    /**
     * Dépassement moyen du budget à partir duquel le baisser n'a pas de sens.
     */
    public const DEPASSEMENT_TOLERE = 100;

    /**
     * Part des jours où des repas doivent être notés pour juger la consommation.
     */
    public const PART_JOURS_NOTES = 0.7;

    private const JOURS_PESES_MINIMUM = 5;

    public readonly CarbonImmutable $debut;

    public readonly CarbonImmutable $fin;

    /**
     * Pente visée, signée : négative pour une perte.
     */
    public readonly float $penteVisee;

    public readonly ?float $pente;

    /**
     * Calories moyennes des jours notés, `null` s'il y en a trop peu.
     */
    public readonly ?int $consommationMoyenne;

    /**
     * Dépense déduite de la consommation et de la pente réelles (FR-40).
     */
    public readonly ?int $maintenanceObservee;

    /**
     * Protéines moyennes des jours complets de la période (FR-68).
     *
     * @var array{moyenne: ?int, complets: int, estimes: int, incomplets: int}
     */
    public readonly array $proteines;

    private readonly bool $peseesSuffisantes;

    /**
     * @param  Collection<int, Meal>  $repas
     */
    public function __construct(
        private readonly Goal $objectif,
        private readonly WeightTrend $tendance,
        private readonly Collection $repas,
        ?CarbonInterface $dernierBilan,
        int $intervalle,
        CarbonInterface $aujourdhui,
        private readonly ?Sex $sexe,
        ?ProteinEstimator $estimateur = null,
    ) {
        $this->fin = CarbonImmutable::parse($aujourdhui->toDateString());
        $depart = CarbonImmutable::parse(($dernierBilan ?? $this->fin->subDays($intervalle))->toDateString());
        $this->debut = $depart->min($this->fin->subDays(self::JOURS_MINIMUM));

        $this->penteVisee = 0.0 - (float) $objectif->target_rate_kg_per_week;
        $this->peseesSuffisantes = $this->verifierLesPesees();
        $this->pente = $this->peseesSuffisantes ? $tendance->pente($this->debut, $this->fin) : null;
        $this->consommationMoyenne = $this->calculerLaConsommation();
        $this->proteines = (new ProteinIntake($repas->reject(fn (Meal $unRepas): bool => $unRepas->eaten_at->lt($this->debut) || $tendance->estSuspendu($unRepas->eaten_at)), new Collection, $estimateur))
            ->moyenne($this->debut, $this->fin->subDay());
        $this->maintenanceObservee = $this->calculerLaMaintenance();
    }

    /**
     * Bilan de l'utilisateur connecté, `null` s'il n'a pas d'objectif.
     */
    public static function utilisateurCourant(int $intervalle, CarbonInterface $aujourdhui): ?self
    {
        $objectif = Goal::courant();

        return $objectif === null ? null : new self(
            $objectif,
            new WeightTrend(WeighIn::query()->get(), SuspensionPeriod::query()->get()),
            Meal::query()->get([...ProteinIntake::COLONNES, 'context_tag'])->toBase(),
            Review::dernier()?->reviewed_on,
            $intervalle,
            $aujourdhui,
            Profile::query()->first()?->sex,
            new ProteinEstimator(ReferenceFood::query()->get()),
        );
    }

    /**
     * Écart de pente : positif si la perte est plus lente que visé.
     */
    public function ecart(): ?float
    {
        return $this->pente === null ? null : round($this->pente - $this->penteVisee, 2);
    }

    /**
     * L'écart est-il significatif sur toute la période, et encore du même côté
     * sur sa seconde moitié ? (FR-39 : « significatif et persistant »)
     */
    public function ecartPersistant(): bool
    {
        $ecart = $this->ecart();
        $milieu = $this->debut->addDays(intdiv((int) $this->debut->diffInDays($this->fin), 2));
        $penteRecente = $this->tendance->pente($milieu, $this->fin);

        if ($ecart === null || $penteRecente === null || abs($ecart) < self::ECART_SIGNIFICATIF) {
            return false;
        }

        $ecartRecent = round($penteRecente - $this->penteVisee, 2);

        return abs($ecartRecent) >= self::ECART_SIGNIFICATIF && ($ecartRecent > 0) === ($ecart > 0);
    }

    /**
     * Budget quotidien proposé, `null` s'il n'y a pas lieu de le changer.
     */
    public function budgetPropose(): ?int
    {
        if (! $this->ecartPersistant() || ($this->ecart() > 0 && $this->depasseLeBudget())) {
            return null;
        }

        $ajustement = (int) (round(abs((float) $this->ecart()) * CalorieBudget::KCAL_PAR_KG / 7 / 50) * 50);
        $ajustement = min($ajustement, self::AJUSTEMENT_MAX);
        $actuel = $this->objectif->daily_calorie_budget;

        if ($this->ecart() < 0) {
            return $actuel + $ajustement;
        }

        $propose = max($actuel - $ajustement, CalorieBudget::plancher($this->sexe));

        return $propose < $actuel ? $propose : null;
    }

    /**
     * Calories visées à la suite d'un changement de budget (FR-67) : décalées
     * d'autant, sans dépasser le budget ni passer sous le minimum conseillé, sauf
     * si l'utilisateur les avait déjà fixées plus bas. `null` s'il n'en a pas.
     */
    public function viseesPour(int $budget): ?int
    {
        $visees = $this->objectif->calorie_target_kcal;

        if ($visees === null) {
            return null;
        }

        return min($budget, max(
            $visees + $budget - $this->objectif->daily_calorie_budget,
            min($visees, CalorieBudget::plancher($this->sexe)),
        ));
    }

    /**
     * Moyennes de la période face aux objectifs à deux niveaux de l'utilisateur
     * (FR-67, FR-68), en phrases ; vide s'il n'en a pas fixé. Manquer la valeur
     * visée n'est pas un échec : seule la limite l'est.
     *
     * @return list<string>
     */
    public function constats(): array
    {
        $constats = [];
        $visees = $this->objectif->calorie_target_kcal;

        if ($visees !== null && $this->consommationMoyenne !== null) {
            $constats[] = 'Calories : '.Nombre::entier($this->consommationMoyenne).' kcal par jour en moyenne, '
                .match (NiveauObjectif::calories($this->consommationMoyenne, $visees, $this->objectif->daily_calorie_budget)) {
                    NiveauObjectif::Atteint => 'dans les '.Nombre::entier($visees).' kcal visées.',
                    NiveauObjectif::Acceptable => 'au-delà des '.Nombre::entier($visees).' kcal visées mais dans le budget de '.Nombre::entier($this->objectif->daily_calorie_budget).' kcal.',
                    NiveauObjectif::HorsLimite => 'au-dessus du budget de '.Nombre::entier($this->objectif->daily_calorie_budget).' kcal.',
                };
        }

        [$cible, $minimum] = [$this->objectif->protein_target_g, $this->objectif->protein_minimum_g];

        if ($cible === null && $minimum === null) {
            return $constats;
        }

        if ($this->proteines['moyenne'] === null || $this->proteines['complets'] < ProteinIntake::JOURS_POUR_JUGER) {
            $constats[] = 'Protéines : trop peu de jours où les protéines de tous les repas sont notées ou estimables pour conclure ('.$this->proteines['complets'].').';

            return $constats;
        }

        $constats[] = 'Protéines : '.Nombre::entier($this->proteines['moyenne']).' g par jour en moyenne sur '.$this->proteines['complets'].' jours complets'
            .($this->proteines['estimes'] === 0 ? '' : ' (dont '.$this->proteines['estimes'].' avec des protéines estimées)').', '
            .match (NiveauObjectif::proteines($this->proteines['moyenne'], $cible, $minimum)) {
                NiveauObjectif::HorsLimite => 'sous votre minimum de '.Nombre::entier((int) $minimum).' g.',
                NiveauObjectif::Acceptable => ($minimum === null ? '' : 'au-dessus du minimum de '.Nombre::entier($minimum).' g, ').'sous les '.Nombre::entier((int) $cible).' g visés.',
                default => $cible === null ? 'au-dessus de votre minimum de '.Nombre::entier((int) $minimum).' g.' : 'les '.Nombre::entier($cible).' g visés sont atteints.',
            };

        return $constats;
    }

    /**
     * Ce que montrent les données et pourquoi un ajustement est proposé ou non.
     */
    public function analyse(): string
    {
        if ($this->pente === null && $this->tendance->comporteUneSuspension($this->debut, $this->fin)) {
            return 'Impossible de mesurer votre pente : la suspension laisse trop peu de jours de suivi, ou trop peu de pesées, sur la période. Gardez votre budget et refaites le bilan après deux à trois semaines de pesées régulières.';
        }

        if ($this->pente === null) {
            return 'Pas assez de pesées pour mesurer votre pente : il en faut au moins '.self::JOURS_PESES_MINIMUM.' jours différents, hors suspension, répartis sur la période. Gardez votre budget et pesez-vous plus régulièrement.';
        }

        $ecart = (float) $this->ecart();

        if (abs($ecart) < self::ECART_SIGNIFICATIF) {
            return 'Votre poids évolue au rythme visé. Rien à changer.';
        }

        $constat = $ecart > 0 ? 'Votre poids baisse moins vite que visé' : 'Votre poids baisse plus vite que visé';

        if (! $this->ecartPersistant()) {
            return $constat.' sur l\'ensemble de la période, mais plus sur sa seconde moitié. Attendez le prochain bilan avant de changer votre budget.';
        }

        if ($ecart > 0 && $this->depasseLeBudget()) {
            return $constat.', mais vous avez mangé en moyenne '.Nombre::entier((int) $this->consommationMoyenne).' kcal par jour, au-dessus de votre budget de '.Nombre::entier($this->objectif->daily_calorie_budget).' kcal. Le baisser n\'aiderait pas : essayez d\'abord de le tenir, ou choisissez un budget plus réaliste.';
        }

        if ($this->budgetPropose() === null) {
            return $constat.', mais votre budget est déjà au minimum conseillé sans suivi médical ('.Nombre::entier(CalorieBudget::plancher($this->sexe)).' kcal). Augmentez plutôt votre activité, réduisez le rythme visé ou parlez-en à un professionnel de santé.';
        }

        return $constat.', de façon persistante. Un ajustement progressif de votre budget est proposé'
            .($this->consommationMoyenne === null ? ' ; vos repas sont trop peu notés pour vérifier que le budget actuel est bien suivi.' : '.');
    }

    /**
     * Semaines de la période, de la plus ancienne à la plus récente : variation
     * du poids moyen, calories et contextes des repas, pour rapprocher un
     * ralentissement des repas en société (CU-6). Les jours de suspension ne
     * comptent pas ; une semaine n'a de variation que si ni elle ni la
     * précédente, à laquelle elle se compare, n'en contiennent.
     *
     * @return list<array{debut: CarbonImmutable, fin: CarbonImmutable, variation: ?float, ralentie: bool, suspendue: bool, kcal: ?int, contextes: string}>
     */
    public function semaines(): array
    {
        $semaines = [];

        for ($fin = $this->fin; $fin->subDays(7)->greaterThanOrEqualTo($this->debut); $fin = $fin->subDays(7)) {
            $debut = $fin->subDays(6);
            $avant = $this->tendance->moyenneMobile($fin->subDays(7));
            $apres = $this->tendance->moyenneMobile($fin);
            $comparable = ! $this->tendance->comporteUneSuspension($debut->subDays(7), $fin);
            $variation = ! $comparable || $avant === null || $apres === null ? null : round($apres - $avant, 2);
            $repas = $this->repas->filter(fn (Meal $unRepas): bool => $unRepas->eaten_at->toDateString() >= $debut->toDateString() && $unRepas->eaten_at->toDateString() <= $fin->toDateString()
                && ! $this->tendance->estSuspendu($unRepas->eaten_at));
            $parJour = $repas->filter(fn (Meal $unRepas): bool => ! $unRepas->eaten_at->isSameDay($this->fin))
                ->groupBy(fn (Meal $unRepas): string => $unRepas->eaten_at->toDateString())
                ->map(fn (Collection $duJour): int => (int) $duJour->sum('estimated_kcal'));

            array_unshift($semaines, [
                'debut' => $debut,
                'fin' => $fin,
                'variation' => $variation,
                'ralentie' => $variation !== null && $variation - $this->penteVisee >= self::ECART_SIGNIFICATIF,
                'suspendue' => $this->tendance->comporteUneSuspension($debut, $fin),
                'kcal' => $parJour->isEmpty() ? null : (int) round((float) $parJour->avg()),
                'contextes' => $repas->whereNotNull('context_tag')->countBy('context_tag')->map(fn (int $nombre, string $contexte): string => $contexte.' × '.$nombre)->implode(', '),
            ]);
        }

        return $semaines;
    }

    private function depasseLeBudget(): bool
    {
        return $this->consommationMoyenne !== null
            && $this->consommationMoyenne > $this->objectif->daily_calorie_budget + self::DEPASSEMENT_TOLERE;
    }

    /**
     * Assez de jours pesés, et étalés sur au moins la moitié de la période. Le
     * temps passé en suspension, entre deux intervalles de suivi, ne compte pas.
     */
    private function verifierLesPesees(): bool
    {
        $intervalles = $this->tendance->joursSuivis($this->debut, $this->fin);
        $etalement = array_sum(array_map(fn (array $jours): float => $jours[0]->diffInDays($jours[count($jours) - 1]), $intervalles));

        return array_sum(array_map(count(...), $intervalles)) >= self::JOURS_PESES_MINIMUM
            && $etalement * 2 >= $this->debut->diffInDays($this->fin);
    }

    private function calculerLaConsommation(): ?int
    {
        $suivis = 0;

        for ($jour = $this->debut; $jour->isBefore($this->fin); $jour = $jour->addDay()) {
            $suivis += $this->tendance->estSuspendu($jour) ? 0 : 1;
        }

        $parJour = $this->repas
            ->filter(fn (Meal $repas): bool => $repas->eaten_at->toDateString() >= $this->debut->toDateString()
                && $repas->eaten_at->toDateString() < $this->fin->toDateString()
                && ! $this->tendance->estSuspendu($repas->eaten_at))
            ->groupBy(fn (Meal $repas): string => $repas->eaten_at->toDateString())
            ->map(fn (Collection $duJour): int => (int) $duJour->sum('estimated_kcal'));

        return $suivis === 0 || $parJour->count() < $suivis * self::PART_JOURS_NOTES ? null : (int) round((float) $parJour->avg());
    }

    private function calculerLaMaintenance(): ?int
    {
        if ($this->pente === null || $this->consommationMoyenne === null) {
            return null;
        }

        $maintenance = (int) (round(($this->consommationMoyenne - $this->pente * CalorieBudget::KCAL_PAR_KG / 7) / 10) * 10);

        // hors de ces bornes, ce sont les saisies qui sont en cause
        return $maintenance >= 1000 && $maintenance <= 6000 ? $maintenance : null;
    }
}
