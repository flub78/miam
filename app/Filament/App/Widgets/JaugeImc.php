<?php

namespace App\Filament\App\Widgets;

use App\Enums\ZoneCorpulence;
use App\Exceptions\DonneesInsuffisantes;
use App\Models\Profile;
use App\Services\Bmi;
use App\Services\WeightTrend;
use Carbon\CarbonImmutable;
use Laraskel\Charts\Donnees\Bande;
use Laraskel\Charts\Donnees\JeuDeDonnees;
use Laraskel\Charts\Periode;
use Laraskel\Charts\TypeGraphique;
use Laraskel\Charts\Widgets\Graphique;

/**
 * Jauge de l'IMC actuel (FR-29) : un demi-cercle découpé en zones de corpulence
 * de l'OMS, dont l'aiguille pointe l'IMC du poids de référence de la tendance
 * (moyenne mobile 7 jours, à défaut la dernière pesée).
 */
class JaugeImc extends Graphique
{
    /**
     * Échelle de la jauge : au-delà, l'aiguille reste en butée.
     */
    public const IMC_MINIMUM = 15.0;

    public const IMC_MAXIMUM = 45.0;

    protected ?string $heading = 'IMC actuel';

    protected ?string $description = 'IMC = poids (kg) ÷ taille² (m), calculé sur la moyenne de vos pesées des 7 derniers jours.';

    protected int|string|array $columnSpan = 'full';

    protected static ?int $sort = 3;

    protected ?string $emptyStateDescription = 'Saisissez votre première pesée dans « Pesées » pour voir votre IMC.';

    protected function type(): TypeGraphique
    {
        return TypeGraphique::Jauge;
    }

    protected function jeuDeDonnees(?Periode $periode): JeuDeDonnees
    {
        $tendance = WeightTrend::utilisateurCourant();
        $dernierPoids = $tendance->dernierPoids();

        if ($dernierPoids === null) {
            return JeuDeDonnees::vide();
        }

        $taille = Profile::query()->value('height_cm');

        if ($taille === null) {
            throw new DonneesInsuffisantes('Renseignez votre taille dans « Mon profil » pour afficher votre IMC.');
        }

        $poids = $tendance->moyenneMobile(CarbonImmutable::today()) ?? (float) $dernierPoids;
        $imc = Bmi::calculer($poids, (int) $taille);

        return JeuDeDonnees::jaugeAZones(
            'IMC',
            $imc,
            array_map(
                fn (ZoneCorpulence $zone): Bande => new Bande($zone->libelle(), $zone->minimum(), $zone->maximum(), $zone->couleur()),
                ZoneCorpulence::cases(),
            ),
            self::IMC_MINIMUM,
            self::IMC_MAXIMUM,
            sprintf('IMC actuel : %s — %s', number_format($imc, 1, ',', ' '), Bmi::zone($imc)->libelle()),
        );
    }
}
