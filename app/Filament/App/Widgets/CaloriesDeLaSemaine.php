<?php

namespace App\Filament\App\Widgets;

use App\Enums\FamilleMoment;
use App\Models\Meal;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Filament\Widgets\Widget;
use Illuminate\Support\Collection;
use Laraskel\Charts\Widgets\Graphique;
use Livewire\Attributes\On;

/**
 * Calories de la semaine en cours, du lundi à aujourd'hui, réparties par moment de
 * repas (FR-64).
 */
class CaloriesDeLaSemaine extends Widget
{
    protected static ?int $sort = 2;

    protected string $view = 'filament.app.widgets.calories-de-la-semaine';

    /**
     * Recalcule après une écriture sur la même page (FR-32).
     */
    #[On(Graphique::EVENEMENT_RAFRAICHIR)]
    public function rafraichir(): void {}

    /**
     * @return array<string, mixed>
     */
    protected function getViewData(): array
    {
        $jours = $this->jours();

        return [
            'jours' => $jours,
            'maximum' => max(1, ...array_column($jours, 'total')),
            'familles' => array_values(array_filter(
                FamilleMoment::cases(),
                fn (FamilleMoment $famille): bool => array_filter(array_column(array_column($jours, 'parts'), $famille->value)) !== [],
            )),
        ];
    }

    /**
     * Calories de chaque jour, par famille de moment (clé : valeur de l'enum, dans
     * l'ordre de la journée).
     *
     * @return list<array{jour: CarbonImmutable, total: int, parts: array<string, int>}>
     */
    public function jours(): array
    {
        $aujourdhui = CarbonImmutable::today();
        $lundi = $aujourdhui->startOfWeek(CarbonInterface::MONDAY);
        $repas = Meal::query()
            ->whereBetween('eaten_at', [$lundi, $aujourdhui->endOfDay()])
            ->get(['id', 'user_id', 'eaten_at', 'moment', 'estimated_kcal'])
            ->groupBy(fn (Meal $unRepas): string => $unRepas->eaten_at->toDateString());
        $jours = [];

        for ($jour = $lundi; $jour->lessThanOrEqualTo($aujourdhui); $jour = $jour->addDay()) {
            /** @var Collection<int, Meal> $duJour */
            $duJour = $repas->get($jour->toDateString(), new Collection);
            $parts = [];

            foreach (FamilleMoment::cases() as $famille) {
                $parts[$famille->value] = (int) $duJour
                    ->filter(fn (Meal $unRepas): bool => FamilleMoment::duMoment($unRepas->moment) === $famille)
                    ->sum('estimated_kcal');
            }

            $jours[] = ['jour' => $jour, 'total' => array_sum($parts), 'parts' => $parts];
        }

        return $jours;
    }
}
