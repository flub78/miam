<?php

namespace App\Filament\App\Widgets;

use App\Services\LoggingRegularity;
use App\Services\Nombre;
use Carbon\CarbonImmutable;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;
use Illuminate\Support\Facades\Auth;
use Laraskel\Charts\Widgets\Graphique;
use Livewire\Attributes\On;

/**
 * Régularité de saisie (FR-51) : pesées et repas des 7 derniers jours, comparés
 * à l'habitude ; une baisse marquée est signalée, sauf pendant une suspension.
 */
class Regularite extends StatsOverviewWidget
{
    protected static ?int $sort = 11;

    protected ?string $heading = 'Régularité de saisie';

    protected ?string $pollingInterval = null;

    #[On(Graphique::EVENEMENT_RAFRAICHIR)]
    public function rafraichir(): void {}

    /**
     * @return list<Stat>
     */
    protected function getStats(): array
    {
        $regularite = LoggingRegularity::deUtilisateur((int) Auth::id());
        $aujourdhui = CarbonImmutable::today();
        $comptes = $regularite->comptes($aujourdhui);
        $evolution = $regularite->evolution($aujourdhui);

        return [
            $this->stat('Pesées sur 7 jours', $comptes['pesees'], $evolution['pesees']),
            $this->stat('Repas sur 7 jours', $comptes['repas'], $evolution['repas']),
        ];
    }

    /**
     * @param  array{habitude: ?float, baisse: bool}  $evolution
     */
    private function stat(string $libelle, int $nombre, array $evolution): Stat
    {
        $stat = Stat::make($libelle, Nombre::entier($nombre));

        if ($evolution['habitude'] === null) {
            return $stat->description('La comparaison viendra après deux semaines de suivi.');
        }

        $habitude = 'd\'habitude '.Nombre::decimal($evolution['habitude'], fmod($evolution['habitude'], 1.0) === 0.0 ? 0 : 1).' par semaine';

        return $evolution['baisse']
            ? $stat->description('Baisse marquée : '.$habitude.'. Reprenez vos saisies pour garder un suivi fiable.')->color('warning')
            : $stat->description(ucfirst($habitude));
    }
}
