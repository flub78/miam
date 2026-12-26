<?php

namespace App\Services;

use App\Models\Meal;
use App\Models\SuspensionPeriod;
use App\Models\WeighIn;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * Régularité de saisie (FR-48, FR-51) : pesées et repas enregistrés sur 7
 * jours, et baisse marquée par rapport aux semaines précédentes.
 *
 * La baisse se mesure sur les 7 derniers jours révolus hors suspension, comparés
 * aux 28 jours suivis d'avant : ni la journée en cours, incomplète, ni un voyage
 * ne déclenchent d'alarme.
 */
final class LoggingRegularity
{
    public const JOURS = 7;

    /**
     * Semaines de référence, hors suspension.
     */
    public const SEMAINES_REFERENCE = 4;

    /**
     * Une baisse est marquée quand il reste moins de cette part de l'habitude.
     */
    public const SEUIL = 0.5;

    /**
     * Habitude par semaine en dessous de laquelle une baisse ne veut rien dire.
     *
     * @var array<string, int>
     */
    private const HABITUDE_MINIMALE = ['pesees' => 2, 'repas' => 7];

    /**
     * Nombre de saisies par jour (Y-m-d).
     *
     * @var array{pesees: array<string, int>, repas: array<string, int>}
     */
    private array $parJour;

    /**
     * @param  Collection<int, covariant CarbonInterface>  $pesees  dates des pesées
     * @param  Collection<int, covariant CarbonInterface>  $repas  dates des repas
     * @param  Collection<int, SuspensionPeriod>  $suspensions
     */
    public function __construct(Collection $pesees, Collection $repas, private Collection $suspensions)
    {
        $compter = fn (Collection $dates): array => $dates->countBy(fn (CarbonInterface $date): string => $date->toDateString())->all();

        $this->parJour = ['pesees' => $compter($pesees), 'repas' => $compter($repas)];
    }

    public static function deUtilisateur(int $idUtilisateur): self
    {
        return new self(
            WeighIn::query()->withoutGlobalScopes()->where('user_id', $idUtilisateur)->get(['id', 'measured_on'])->map(fn (WeighIn $pesee): Carbon => $pesee->measured_on)->toBase(),
            Meal::query()->withoutGlobalScopes()->where('user_id', $idUtilisateur)->get(['id', 'eaten_at'])->map(fn (Meal $repas): Carbon => $repas->eaten_at)->toBase(),
            SuspensionPeriod::query()->withoutGlobalScopes()->where('user_id', $idUtilisateur)->get()->toBase(),
        );
    }

    /**
     * Saisies des 7 jours finissant à `$jour` inclus.
     *
     * @return array{pesees: int, repas: int}
     */
    public function comptes(CarbonInterface $jour): array
    {
        $fin = CarbonImmutable::parse($jour->toDateString());
        $jours = array_map(fn (int $recul): string => $fin->subDays($recul)->toDateString(), range(0, self::JOURS - 1));

        return ['pesees' => $this->total('pesees', $jours), 'repas' => $this->total('repas', $jours)];
    }

    /**
     * Habitude (moyenne par semaine sur la référence) et baisse marquée, pour
     * les pesées et les repas ; habitude `null` tant qu'il n'y a pas deux
     * semaines suivies.
     *
     * @return array{pesees: array{habitude: ?float, baisse: bool}, repas: array{habitude: ?float, baisse: bool}}
     */
    public function evolution(CarbonInterface $aujourdhui): array
    {
        return [
            'pesees' => $this->evolutionDe('pesees', $aujourdhui),
            'repas' => $this->evolutionDe('repas', $aujourdhui),
        ];
    }

    /**
     * @param  'pesees'|'repas'  $type
     * @return array{habitude: ?float, baisse: bool}
     */
    private function evolutionDe(string $type, CarbonInterface $aujourdhui): array
    {
        $premier = $this->parJour[$type] === [] ? null : min(array_keys($this->parJour[$type]));
        $jours = $premier === null ? [] : $this->joursSuivis($premier, $aujourdhui);
        $recents = array_slice($jours, 0, self::JOURS);
        $reference = array_slice($jours, self::JOURS);

        if (count($reference) < self::JOURS) {
            return ['habitude' => null, 'baisse' => false];
        }

        $habitude = $this->total($type, $reference) / count($reference) * self::JOURS;

        return [
            'habitude' => round($habitude, 1),
            'baisse' => ! $this->estSuspendu($aujourdhui)
                && $habitude >= self::HABITUDE_MINIMALE[$type]
                && $this->total($type, $recents) < $habitude * self::SEUIL,
        ];
    }

    /**
     * Jours révolus hors suspension, du plus récent au plus ancien, depuis la
     * première saisie et dans la limite utile.
     *
     * @return list<string>
     */
    private function joursSuivis(string $premier, CarbonInterface $aujourdhui): array
    {
        $jours = [];
        $maximum = self::JOURS * (1 + self::SEMAINES_REFERENCE);

        for ($jour = CarbonImmutable::parse($aujourdhui->toDateString())->subDay(); $jour->toDateString() >= $premier && count($jours) < $maximum; $jour = $jour->subDay()) {
            if (! $this->estSuspendu($jour)) {
                $jours[] = $jour->toDateString();
            }
        }

        return $jours;
    }

    private function estSuspendu(CarbonInterface $jour): bool
    {
        return $this->suspensions->contains(fn (SuspensionPeriod $periode): bool => $periode->couvre($jour));
    }

    /**
     * @param  'pesees'|'repas'  $type
     * @param  list<string>  $jours
     */
    private function total(string $type, array $jours): int
    {
        return array_sum(array_map(fn (string $jour): int => $this->parJour[$type][$jour] ?? 0, $jours));
    }
}
