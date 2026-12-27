<?php

namespace App\Filament\App\Widgets;

use App\Enums\NiveauObjectif;
use App\Models\Goal;
use App\Services\Nombre;
use App\Services\ProteinIntake;
use Carbon\CarbonImmutable;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;
use Laraskel\Charts\Widgets\Graphique;
use Livewire\Attributes\On;

/**
 * Protéines (FR-68) : le total du jour, sans jugement, et la moyenne des
 * derniers jours complets, comparée à l'objectif de l'utilisateur. Affiché
 * seulement s'il a fixé une cible ou un minimum.
 */
class Proteines extends StatsOverviewWidget
{
    protected static ?int $sort = 9;

    protected ?string $heading = 'Protéines';

    protected ?string $pollingInterval = null;

    public static function canView(): bool
    {
        $objectif = Goal::courant();

        return $objectif?->protein_target_g !== null || $objectif?->protein_minimum_g !== null;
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
        $objectif = Goal::courant();
        $proteines = ProteinIntake::utilisateurCourant($aujourdhui);
        $duJour = $proteines->duJour($aujourdhui);
        $recent = $proteines->moyenneRecente($aujourdhui);
        $niveau = $recent['moyenne'] === null || $recent['complets'] < ProteinIntake::JOURS_POUR_JUGER
            ? null
            : NiveauObjectif::proteines($recent['moyenne'], $objectif?->protein_target_g, $objectif?->protein_minimum_g);

        return [
            Stat::make('Aujourd\'hui', Nombre::entier((int) round($duJour['total'])).' g')
                ->description(implode(' ', array_filter([
                    $duJour['estimes'] === 0 ? null : sprintf('Dont %d repas estimé(s) d\'après les aliments.', $duJour['estimes']),
                    $duJour['incomplets'] === 0 ? null : sprintf('%d repas sans protéines, non estimable(s).', $duJour['incomplets']),
                ])) ?: 'Seule la moyenne se compare à l\'objectif.'),
            Stat::make(sprintf('Moyenne sur %d jours', ProteinIntake::JOURS_MOYENNE), $recent['moyenne'] === null ? '—' : Nombre::entier($recent['moyenne']).' g/jour')
                ->description(self::detail($recent, $objectif, $niveau))
                ->color($niveau?->couleur() ?? 'gray'),
        ];
    }

    /**
     * @param  array{moyenne: ?int, complets: int, estimes: int, incomplets: int}  $recent
     */
    private static function detail(array $recent, ?Goal $objectif, ?NiveauObjectif $niveau): string
    {
        return implode(' ', array_filter([
            match ($niveau) {
                NiveauObjectif::Atteint => 'Objectif atteint.',
                NiveauObjectif::HorsLimite => 'Sous votre minimum.',
                default => null,
            },
            implode(', ', array_filter([
                $objectif?->protein_target_g === null ? null : 'Visé : '.Nombre::entier($objectif->protein_target_g).' g',
                $objectif?->protein_minimum_g === null ? null : 'minimum : '.Nombre::entier($objectif->protein_minimum_g).' g',
            ])).'.',
            $recent['complets'] < ProteinIntake::JOURS_POUR_JUGER ? 'Trop peu de jours complets pour conclure ('.$recent['complets'].').' : null,
            $recent['estimes'] === 0 ? null : sprintf('%d jour(s) en partie estimé(s) d\'après les aliments.', $recent['estimes']),
            $recent['incomplets'] === 0 ? null : sprintf('%d jour(s) exclu(s) : un repas sans protéines, non estimable.', $recent['incomplets']),
        ]));
    }
}
