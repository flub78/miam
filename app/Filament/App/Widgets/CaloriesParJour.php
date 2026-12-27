<?php

namespace App\Filament\App\Widgets;

use App\Exceptions\DonneesInsuffisantes;
use App\Models\Goal;
use App\Models\Profile;
use App\Services\CalorieBudget;
use App\Services\DailyBalance;
use App\Services\WeightTrend;
use Carbon\CarbonImmutable;
use Laraskel\Charts\Donnees\JeuDeDonnees;
use Laraskel\Charts\Donnees\Serie;
use Laraskel\Charts\Palette;
use Laraskel\Charts\Periode;
use Laraskel\Charts\TypeGraphique;
use Laraskel\Charts\Widgets\Graphique;

/**
 * Calories par jour (FR-30) : une barre par jour, du vert (au budget ou en
 * dessous) au vermillon (à la maintenance ou au-delà), avec les repères
 * « budget » et « maintenance ».
 */
class CaloriesParJour extends Graphique
{
    public const COULEUR_BUDGET = Palette::COULEURS[2];

    /**
     * Vert clair : au-delà des calories visées, mais dans le budget.
     */
    public const COULEUR_DANS_LE_BUDGET = '#7FCEB9';

    public const COULEUR_VISEES = Palette::COULEURS[3];

    public const COULEUR_MAINTENANCE = Palette::COULEURS[5];

    protected ?string $heading = 'Calories par jour';

    protected ?string $description = 'Vert : au budget ou en dessous ; vers le rouge en approchant de la maintenance. En pointillés, le budget et la maintenance.';

    protected bool $selecteurPeriode = true;

    protected Periode $periodeParDefaut = Periode::QuatreSemaines;

    protected int|string|array $columnSpan = 'full';

    protected static ?int $sort = 10;

    protected ?string $emptyStateDescription = 'Enregistrez vos repas dans « Repas » pour voir vos calories jour par jour.';

    public function getDescription(): ?string
    {
        return Goal::courant()?->calorie_target_kcal === null
            ? $this->description
            : 'Vert : dans vos calories visées ; vert clair : dans le budget ; vers le rouge en approchant de la maintenance. En pointillés, les calories visées, le budget et la maintenance.';
    }

    protected function type(): TypeGraphique
    {
        return TypeGraphique::Barres;
    }

    protected function jeuDeDonnees(?Periode $periode): JeuDeDonnees
    {
        $bilan = DailyBalance::utilisateurCourant();
        $premier = $bilan->premierJour();

        if ($premier === null) {
            return JeuDeDonnees::vide();
        }

        $aujourdhui = CarbonImmutable::today();
        $debutPeriode = $periode?->debut($aujourdhui);
        $jours = [];

        for ($jour = $debutPeriode !== null && $debutPeriode->greaterThan($premier) ? $debutPeriode : $premier; $jour->lessThanOrEqualTo($aujourdhui); $jour = $jour->addDay()) {
            $jours[] = $jour;
        }

        $calories = array_map(fn (CarbonImmutable $jour): ?int => $bilan->caloriesDuJour($jour) ?: null, $jours);

        if (array_filter($calories) === []) {
            return JeuDeDonnees::vide();
        }

        $maintenance = $this->maintenance();
        $budgets = array_map(fn (CarbonImmutable $jour): ?int => $bilan->budgetDuJour($jour), $jours);
        $visees = array_map(fn (CarbonImmutable $jour): ?int => $bilan->viseesDuJour($jour), $jours);

        $series = [new Serie(
            'Calories',
            $calories,
            couleursParPoint: array_map(
                fn (?int $kcal, ?int $budget, ?int $visees): string => self::couleur($kcal ?? 0, $budget, $maintenance, $visees),
                $calories,
                $budgets,
                $visees,
            ),
            unite: 'kcal',
        )];

        if (array_filter($visees) !== []) {
            $series[] = new Serie('Calories visées', $visees, couleur: self::COULEUR_VISEES, pointilles: true, unite: 'kcal');
        }

        if (array_filter($budgets) !== []) {
            $series[] = new Serie('Budget', $budgets, couleur: self::COULEUR_BUDGET, pointilles: true, unite: 'kcal');
        }

        if ($maintenance !== null) {
            $series[] = new Serie('Maintenance', array_fill(0, count($jours), $maintenance), couleur: self::COULEUR_MAINTENANCE, pointilles: true, unite: 'kcal');
        }

        return new JeuDeDonnees(
            array_map(fn (CarbonImmutable $jour): string => $jour->format(count($jours) > 366 ? 'd/m/y' : 'd/m'), $jours),
            $series,
            axeY: 'kcal',
            minimumY: 0,
        );
    }

    /**
     * Couleur d'une barre : vert jusqu'au budget, dégradé jusqu'au vermillon à
     * la maintenance ; gris sans budget. Vert clair entre les calories visées,
     * si l'utilisateur en a fixé, et le budget (FR-67).
     */
    public static function couleur(int $kcal, ?int $budget, ?int $maintenance, ?int $visees = null): string
    {
        if ($budget === null) {
            return Palette::NEUTRE;
        }

        if ($kcal <= $budget) {
            return $visees !== null && $kcal > $visees ? self::COULEUR_DANS_LE_BUDGET : self::COULEUR_BUDGET;
        }

        if ($maintenance === null || $maintenance <= $budget || $kcal >= $maintenance) {
            return self::COULEUR_MAINTENANCE;
        }

        $part = ($kcal - $budget) / ($maintenance - $budget);
        [$depart, $arrivee] = [sscanf(self::COULEUR_BUDGET, '#%02x%02x%02x'), sscanf(self::COULEUR_MAINTENANCE, '#%02x%02x%02x')];

        return vsprintf('#%02X%02X%02X', array_map(
            fn (int $a, int $b): int => (int) round($a + ($b - $a) * $part),
            $depart,
            $arrivee,
        ));
    }

    /**
     * Dépense de maintenance estimée au poids actuel, `null` si le profil ou
     * les pesées ne permettent pas le calcul.
     */
    private function maintenance(): ?int
    {
        $tendance = WeightTrend::utilisateurCourant();
        $poids = $tendance->moyenneMobile(CarbonImmutable::today()) ?? $tendance->dernierPoids();

        if ($poids === null) {
            return null;
        }

        try {
            $rythme = (float) (Goal::courant()->target_rate_kg_per_week ?? CalorieBudget::RYTHME_PAR_DEFAUT);

            return CalorieBudget::calculer(Profile::query()->first(), $poids, $rythme)->maintenance;
        } catch (DonneesInsuffisantes) {
            return null;
        }
    }
}
