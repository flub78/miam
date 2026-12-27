<?php

namespace App\Filament\App\Widgets;

use App\Enums\TypeMesure;
use App\Enums\ZoneTourDeTaille;
use App\Exceptions\DonneesInsuffisantes;
use App\Filament\App\Charte;
use App\Filament\App\Widgets\Concerns\JoursSuivis;
use App\Models\BodyMeasurement;
use App\Models\Profile;
use App\Services\WeightTrend;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Laraskel\Charts\Donnees\Bande;
use Laraskel\Charts\Donnees\JeuDeDonnees;
use Laraskel\Charts\Donnees\Serie;
use Laraskel\Charts\Periode;
use Laraskel\Charts\TypeGraphique;
use Laraskel\Charts\Widgets\Graphique;

/**
 * Courbe du rapport tour de taille / taille (FR-65) sur ses zones de risque, avec
 * le repère 0,5, comme dans `pdp`.
 */
class CourbeTourDeTaille extends Graphique
{
    use JoursSuivis;

    protected ?string $heading = 'Tour de taille / taille';

    protected ?string $description = 'Votre tour de taille divisé par votre taille, sur les zones de risque ; en pointillés, le repère 0,5 : un tour de taille inférieur à la moitié de la taille.';

    protected bool $selecteurPeriode = true;

    protected int|string|array $columnSpan = 'full';

    protected static ?int $sort = 7;

    protected ?string $emptyStateDescription = 'Saisissez votre tour de taille dans « Mensurations » pour voir apparaître la courbe.';

    protected function type(): TypeGraphique
    {
        return TypeGraphique::Courbe;
    }

    protected function jeuDeDonnees(?Periode $periode): JeuDeDonnees
    {
        // moyenne du jour, comme pour les pesées
        $mesures = BodyMeasurement::query()->where('kind', TypeMesure::TourDeTaille)->orderBy('measured_on')->get()
            ->groupBy(fn (BodyMeasurement $mesure): string => $mesure->measured_on->toDateString())
            ->map(fn (Collection $duJour): float => (float) $duJour->avg(fn (BodyMeasurement $mesure): float => (float) $mesure->value));
        $premier = $mesures->keys()->first();
        $jours = $this->joursDepuis($premier === null ? null : CarbonImmutable::parse($premier), $periode);
        $taille = Profile::query()->value('height_cm');

        if ($mesures->isNotEmpty() && $taille === null) {
            throw new DonneesInsuffisantes('Renseignez votre taille dans « Mon profil » pour comparer votre tour de taille à votre taille.');
        }

        $rapports = array_map(
            fn (CarbonImmutable $jour): ?float => $mesures->has($jour->toDateString()) ? round($mesures[$jour->toDateString()] / (int) $taille, 3) : null,
            $jours,
        );
        $valeurs = array_filter($rapports, fn (?float $rapport): bool => $rapport !== null);

        if ($valeurs === []) {
            return JeuDeDonnees::vide();
        }

        $valeurs[] = ZoneTourDeTaille::REPERE;

        return new JeuDeDonnees(
            $this->etiquettes($jours),
            [
                new Serie('Tour de taille / taille', $rapports, couleur: Charte::TEINTE_3, couleursParPoint: $this->couleursDesPoints(WeightTrend::utilisateurCourant(), $jours, Charte::TEINTE_3)),
                new Serie('Repère', array_fill(0, count($jours), ZoneTourDeTaille::REPERE), pointilles: true),
            ],
            axeY: 'Rapport',
            minimumY: round(floor(min($valeurs) * 50) / 50 - 0.02, 2),
            maximumY: round(ceil(max($valeurs) * 50) / 50 + 0.02, 2),
            bandes: array_map(
                fn (ZoneTourDeTaille $zone): Bande => new Bande($zone->libelle(), $zone->minimum(), $zone->maximum(), $zone->couleur()),
                ZoneTourDeTaille::cases(),
            ),
        );
    }
}
