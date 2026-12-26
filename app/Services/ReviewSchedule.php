<?php

namespace App\Services;

use App\Models\Goal;
use App\Models\SuspensionPeriod;
use App\Models\TrackingSettings;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;

/**
 * Calendrier des bilans (FR-37, FR-42, FR-43) de l'utilisateur connecté.
 *
 * Une date tombant pendant une suspension, ou dans la semaine qui suit, est
 * repoussée au-delà : le poids d'eau d'un voyage doit d'abord se stabiliser. Le
 * décalage est calculé à la lecture, il suit donc toute correction de la
 * suspension.
 */
final class ReviewSchedule
{
    /**
     * Jours laissés à la stabilisation du poids après une suspension.
     */
    public const JOURS_STABILISATION = 7;

    /**
     * Report proposé quand un bilan est dû, en jours.
     */
    public const JOURS_REPORT = 3;

    /**
     * @param  Collection<int, SuspensionPeriod>  $suspensions
     */
    public function __construct(private TrackingSettings $reglages, private ?CarbonInterface $premierObjectif, private Collection $suspensions) {}

    public static function utilisateurCourant(): self
    {
        return new self(
            TrackingSettings::courants(),
            Goal::query()->oldest('effective_from')->first()?->effective_from,
            SuspensionPeriod::query()->get()->toBase(),
        );
    }

    /**
     * Date du prochain bilan : celle fixée, sinon un intervalle après le premier
     * objectif ; `null` sans objectif.
     */
    public function prochain(): ?CarbonImmutable
    {
        if ($this->premierObjectif === null) {
            return null;
        }

        $date = $this->reglages->next_review_on ?? $this->premierObjectif->copy()->addDays($this->reglages->review_interval_days);

        return $this->horsSuspension($date);
    }

    /**
     * Date proposée pour le bilan suivant, un intervalle après `$jour`.
     */
    public function apres(CarbonInterface $jour): CarbonImmutable
    {
        return $this->horsSuspension($jour->copy()->addDays($this->reglages->review_interval_days));
    }

    /**
     * Un bilan est-il à signaler ? Jamais pendant une suspension ni pendant la
     * stabilisation qui la suit (FR-60).
     */
    public function estDu(CarbonInterface $aujourdhui): bool
    {
        $prochain = $this->prochain();

        return $prochain !== null
            && $prochain->toDateString() <= $aujourdhui->toDateString()
            && $this->horsSuspension($aujourdhui)->isSameDay($aujourdhui);
    }

    /**
     * Repousse le bilan de quelques jours (FR-37).
     */
    public static function reporter(CarbonInterface $aujourdhui): CarbonImmutable
    {
        $date = CarbonImmutable::parse($aujourdhui->toDateString())->addDays(self::JOURS_REPORT);
        TrackingSettings::courants()->fill(['next_review_on' => $date->toDateString()])->save();

        return $date;
    }

    private function horsSuspension(CarbonInterface $jour): CarbonImmutable
    {
        $date = CarbonImmutable::parse($jour->toDateString());

        foreach ($this->suspensions->sortBy(fn (SuspensionPeriod $periode): string => $periode->starts_on->toDateString()) as $periode) {
            $reprise = CarbonImmutable::parse($periode->ends_on->toDateString())->addDays(self::JOURS_STABILISATION);

            if ($date->toDateString() >= $periode->starts_on->toDateString() && $date->isBefore($reprise)) {
                $date = $reprise;
            }
        }

        return $date;
    }
}
