<?php

namespace App\Filament\App\Widgets\Concerns;

use App\Enums\TypeMesure;
use App\Models\SuspensionPeriod;
use App\Models\User;
use App\Services\Mensurations;
use App\Services\WeightTrend;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Laraskel\Charts\Periode;

/**
 * Courbes d'une mensuration : moyenne de chaque jour de l'utilisateur connecté,
 * alignée sur les jours affichés, points grisés pendant une suspension.
 */
trait MensurationsParJour
{
    use JoursSuivis;

    /**
     * @return Collection<string, float>
     */
    protected function mesuresParJour(TypeMesure $type): Collection
    {
        $utilisateur = Auth::user();

        return $utilisateur instanceof User ? Mensurations::parJour($utilisateur, $type) : new Collection;
    }

    /**
     * @param  Collection<string, float>  $mesures
     * @return list<CarbonImmutable>
     */
    protected function joursMesures(Collection $mesures, ?Periode $periode): array
    {
        $premier = $mesures->keys()->first();

        return $this->joursDepuis($premier === null ? null : CarbonImmutable::parse($premier), $periode);
    }

    /**
     * @param  Collection<string, float>  $mesures
     * @param  list<CarbonImmutable>  $jours
     * @return list<?float> une valeur par jour, `null` sans mesure
     */
    protected function valeursAlignees(Collection $mesures, array $jours, int $decimales = 1, float $diviseur = 1): array
    {
        return array_map(function (CarbonImmutable $jour) use ($mesures, $decimales, $diviseur): ?float {
            $valeur = $mesures->get($jour->toDateString());

            return $valeur === null ? null : round($valeur / $diviseur, $decimales);
        }, $jours);
    }

    /**
     * Seules les suspensions servent ici, pas les pesées.
     *
     * @param  list<CarbonImmutable>  $jours
     * @return list<string>
     */
    protected function couleursDesMesures(array $jours, string $couleur): array
    {
        return $this->couleursDesPoints(new WeightTrend(new Collection, SuspensionPeriod::query()->get()), $jours, $couleur);
    }
}
