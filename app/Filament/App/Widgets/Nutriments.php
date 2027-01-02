<?php

namespace App\Filament\App\Widgets;

use App\Enums\Nutriment;
use App\Models\Meal;
use App\Services\Nombre;
use App\Services\NutrientIntake;
use Carbon\CarbonImmutable;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;
use Laraskel\Charts\Widgets\Graphique;
use Livewire\Attributes\On;

/**
 * Fibres, protéines, glucides et lipides du jour, et leur moyenne sur les derniers
 * jours complets (FR-85). Sans objectif, ces chiffres sont donnés sans jugement :
 * l'encart {@see Proteines} compare à part les protéines à leur objectif.
 */
class Nutriments extends StatsOverviewWidget
{
    /**
     * Les fibres d'abord : ce sont elles que l'on suit de plus près.
     */
    private const ORDRE = [Nutriment::Fibres, Nutriment::Proteines, Nutriment::Glucides, Nutriment::Lipides];

    protected static ?int $sort = 2;

    protected ?string $heading = 'Nutriments d\'aujourd\'hui';

    protected ?string $pollingInterval = null;

    /**
     * @var int|array<string, ?int>|null
     */
    protected int|array|null $columns = ['default' => 2, 'lg' => 4];

    public static function canView(): bool
    {
        return Meal::query()->exists();
    }

    /**
     * Recalcule après une écriture sur la même page (FR-32).
     */
    #[On(Graphique::EVENEMENT_RAFRAICHIR)]
    public function rafraichir(): void {}

    /**
     * @return list<Stat>
     */
    protected function getStats(): array
    {
        $aujourdhui = CarbonImmutable::today();
        $apports = NutrientIntake::parNutriment($aujourdhui);

        return array_map(function (Nutriment $nutriment) use ($apports, $aujourdhui): Stat {
            ['jour' => $duJour, 'periode' => $periode] = $apports[$nutriment->value];

            return Stat::make($nutriment->libelle(), self::total($duJour))
                ->description(self::detail($duJour, $periode->moyenneRecente($aujourdhui)));
        }, self::ORDRE);
    }

    /**
     * @param  array{total: float, estimes: int, incomplets: int}  $duJour
     */
    private static function total(array $duJour): string
    {
        $grammes = Nombre::entier((int) round($duJour['total'])).' g';

        return match (true) {
            $duJour['incomplets'] > 0 => $duJour['total'] > 0 ? '≥ '.$grammes : 'Inconnu',
            $duJour['estimes'] > 0 => '≈ '.$grammes,
            default => $grammes,
        };
    }

    /**
     * @param  array{total: float, estimes: int, incomplets: int}  $duJour
     * @param  array{moyenne: ?int, complets: int, estimes: int, incomplets: int}  $recent
     */
    private static function detail(array $duJour, array $recent): string
    {
        return implode(' ', array_filter([
            $duJour['incomplets'] === 0 ? null : sprintf('%d repas aux valeurs incomplètes.', $duJour['incomplets']),
            $duJour['estimes'] === 0 ? null : sprintf('%d repas estimé(s).', $duJour['estimes']),
            $recent['moyenne'] === null || $recent['complets'] < NutrientIntake::JOURS_POUR_JUGER
                ? sprintf('Moyenne : trop peu de jours complets (%d sur %d).', $recent['complets'], NutrientIntake::JOURS_MOYENNE)
                : sprintf('Moyenne : %s g/jour sur %d jours complets%s.', Nombre::entier($recent['moyenne']), $recent['complets'], $recent['estimes'] === 0 ? '' : sprintf(', dont %d en partie estimé(s)', $recent['estimes'])),
        ]));
    }
}
