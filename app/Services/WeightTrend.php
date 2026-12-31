<?php

namespace App\Services;

use App\Models\SuspensionPeriod;
use App\Models\WeighIn;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;

/**
 * Tendance du poids : poids journaliers, moyenne mobile 7 jours (FR-13) et
 * pente en kg par semaine (FR-14).
 *
 * Les pesées d'un jour de suspension sont conservées et restituées par
 * `poidsJournaliers()`, mais exclues de la moyenne mobile et de la pente
 * (FR-61), de même que le poids pris ou perdu entre la dernière pesée d'avant
 * et la première d'après : un voyage ne fausse pas la tendance.
 */
final class WeightTrend
{
    /**
     * Fenêtre de la moyenne mobile, en jours (le jour courant inclus).
     */
    public const FENETRE_JOURS = 7;

    /**
     * @var array<string, float> date Y-m-d => moyenne des pesées du jour
     */
    private array $poidsParJour;

    /**
     * @param  Collection<int, WeighIn>  $pesees
     * @param  Collection<int, SuspensionPeriod>  $suspensions
     */
    public function __construct(Collection $pesees, private Collection $suspensions)
    {
        $this->poidsParJour = $pesees
            ->groupBy(fn (WeighIn $pesee): string => $pesee->measured_on->toDateString())
            ->map(fn (Collection $duJour): float => round((float) $duJour->avg(fn (WeighIn $pesee): float => (float) $pesee->weight_kg), 2))
            ->sortKeys()
            ->all();
    }

    /**
     * Tendance de l'utilisateur connecté (le global scope des modèles restreint
     * les requêtes à ses lignes).
     */
    public static function utilisateurCourant(): self
    {
        return new self(WeighIn::query()->get(), SuspensionPeriod::query()->get());
    }

    /**
     * @return array<string, float> date Y-m-d => poids moyen du jour, tous jours confondus
     */
    public function poidsJournaliers(): array
    {
        return $this->poidsParJour;
    }

    public function premierJour(): ?CarbonImmutable
    {
        $premier = array_key_first($this->poidsParJour);

        return $premier === null ? null : CarbonImmutable::parse($premier);
    }

    /**
     * Poids du dernier jour pesé, `null` sans pesée.
     */
    public function dernierPoids(): ?float
    {
        return $this->poidsParJour === [] ? null : end($this->poidsParJour);
    }

    public function estSuspendu(CarbonInterface $jour): bool
    {
        return $this->suspensions->contains(fn (SuspensionPeriod $periode): bool => $periode->couvre($jour));
    }

    /**
     * Une suspension touche-t-elle la période, bornes incluses ?
     */
    public function comporteUneSuspension(CarbonInterface $debut, CarbonInterface $fin): bool
    {
        return $this->suspensions->contains(fn (SuspensionPeriod $periode): bool => $periode->starts_on->toDateString() <= $fin->toDateString()
            && $periode->ends_on->toDateString() >= $debut->toDateString());
    }

    /**
     * Moyenne des jours pesés hors suspension sur les 7 jours finissant à
     * `$jour`, `null` si aucun. Elle ne remonte pas au-delà d'une suspension :
     * le poids d'avant ne se mélange pas à celui du retour.
     */
    public function moyenneMobile(CarbonInterface $jour): ?float
    {
        $fenetre = $this->fenetre(CarbonImmutable::instance($jour)->startOfDay());

        return $fenetre === [] ? null : round(array_sum($fenetre) / count($fenetre), 2);
    }

    /**
     * Jours pesés entre deux suspensions, dans l'ordre : une liste par
     * intervalle de suivi de la période, bornes incluses.
     *
     * @return list<non-empty-list<CarbonImmutable>>
     */
    public function joursSuivis(CarbonInterface $debut, CarbonInterface $fin): array
    {
        $intervalles = [];

        foreach (array_keys($this->poidsParJour) as $date) {
            $jour = CarbonImmutable::parse($date);

            if ($date < $debut->toDateString() || $date > $fin->toDateString() || $this->estSuspendu($jour)) {
                continue;
            }

            // deux jours séparés par une suspension n'en ont pas le même nombre derrière eux
            $passees = $this->suspensions->filter(fn (SuspensionPeriod $periode): bool => $periode->ends_on->toDateString() < $date)->count();
            $intervalles[$passees][] = $jour;
        }

        return array_values($intervalles);
    }

    /**
     * Pente de la moyenne mobile, en kg par semaine (négative = perte), par
     * régression linéaire sur les jours pesés hors suspension de la période.
     * La pente est commune à tous les intervalles de suivi, mais chacun garde
     * son propre niveau : le poids pris ou perdu pendant une suspension ne
     * compte pas. `null` si aucun intervalle n'a deux jours exploitables.
     */
    public function pente(CarbonInterface $debut, CarbonInterface $fin): ?float
    {
        $origine = CarbonImmutable::instance($debut)->startOfDay();
        $covariance = 0.0;
        $variance = 0.0;

        foreach ($this->joursSuivis($debut, $fin) as $jours) {
            $points = [];

            foreach ($jours as $jour) {
                // une moyenne vaut pour la date moyenne de ses pesées : une fenêtre
                // incomplète, au retour d'une suspension, n'aplatit pas la pente
                $fenetre = $this->fenetre($jour);
                $reculs = array_sum(array_keys($fenetre)) / count($fenetre);
                $points[] = [$origine->diffInDays($jour) - $reculs, round(array_sum($fenetre) / count($fenetre), 2)];
            }

            $moyenneX = array_sum(array_column($points, 0)) / count($points);
            $moyenneY = array_sum(array_column($points, 1)) / count($points);

            foreach ($points as [$x, $y]) {
                $covariance += ($x - $moyenneX) * ($y - $moyenneY);
                $variance += ($x - $moyenneX) ** 2;
            }
        }

        return $variance > 0 ? round($covariance / $variance * 7, 2) : null;
    }

    /**
     * Poids des jours pesés de la fenêtre finissant à `$fin`, arrêtée à la
     * suspension qui précède ces pesées.
     *
     * @return array<int, float> recul en jours => poids
     */
    private function fenetre(CarbonImmutable $fin): array
    {
        $valeurs = [];

        for ($recul = 0; $recul < self::FENETRE_JOURS; $recul++) {
            $date = $fin->subDays($recul);

            if ($this->estSuspendu($date)) {
                if ($valeurs !== []) {
                    break;
                }

                continue;
            }

            $poids = $this->poidsParJour[$date->toDateString()] ?? null;

            if ($poids !== null) {
                $valeurs[$recul] = $poids;
            }
        }

        return $valeurs;
    }
}
