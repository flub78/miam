<?php

namespace App\Services;

use App\Enums\DecisionBilan;
use App\Models\Goal;
use App\Models\JournalEntry;
use App\Models\Review;
use App\Models\TrackingSettings;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Clôture d'un bilan (FR-39 à FR-41) pour l'utilisateur connecté, en une fois :
 * nouvel objectif si le budget ou les calories visées changent, bilan, entrée de journal, date suivante.
 */
final class ReviewRecorder
{
    public static function cloturer(
        PeriodicReview $bilan,
        Goal $objectif,
        DecisionBilan $decision,
        int $budget,
        bool $adopterLaMaintenance,
        ?string $commentaire,
        CarbonImmutable $prochain,
        ?int $visees = null,
    ): Review {
        return DB::transaction(function () use ($bilan, $objectif, $decision, $budget, $adopterLaMaintenance, $commentaire, $prochain, $visees): Review {
            $adopterLaMaintenance = $adopterLaMaintenance && $bilan->maintenanceObservee !== null;

            $visees ??= $bilan->viseesPour($budget);

            if ($budget !== $objectif->daily_calorie_budget || $visees !== $objectif->calorie_target_kcal) {
                self::changerLObjectif($objectif, $budget, $visees, $bilan->fin);
            } else {
                $decision = DecisionBilan::Conserver;
            }

            $conclusion = self::conclusion($bilan, $objectif, $budget, $visees, $adopterLaMaintenance, $commentaire, $prochain);

            $review = Review::create([
                'reviewed_on' => $bilan->fin->toDateString(),
                'period_start' => $bilan->debut->toDateString(),
                'observed_slope_kg_per_week' => $bilan->pente,
                'target_slope_kg_per_week' => $bilan->penteVisee,
                'observed_maintenance_kcal' => $bilan->maintenanceObservee,
                'decision' => $decision,
                'conclusion' => $conclusion,
                'next_review_on' => $prochain->toDateString(),
            ]);

            JournalEntry::create(['review_id' => $review->id, 'entered_on' => $bilan->fin->toDateString(), 'body' => $conclusion]);

            $reglages = TrackingSettings::courants();
            $reglages->fill(['next_review_on' => $prochain->toDateString()]);

            if ($adopterLaMaintenance) {
                $reglages->estimated_maintenance_kcal = $bilan->maintenanceObservee;
            }

            $reglages->save();

            return $review;
        });
    }

    /**
     * Un changement est un nouvel objectif, l'ancien reste dans l'historique (FR-9).
     */
    private static function changerLObjectif(Goal $objectif, int $budget, ?int $visees, CarbonImmutable $jour): void
    {
        $poids = WeightTrend::utilisateurCourant()->dernierPoids();

        Goal::create([
            'effective_from' => $jour->toDateString(),
            'target_weight_kg' => $objectif->target_weight_kg,
            'target_rate_kg_per_week' => $objectif->target_rate_kg_per_week,
            'daily_calorie_budget' => $budget,
            'calorie_target_kcal' => $visees,
            'protein_target_g' => $objectif->protein_target_g,
            'protein_minimum_g' => $objectif->protein_minimum_g,
            'indicative_target_date' => $poids === null ? null : CalorieBudget::dateCibleIndicative($poids, (float) $objectif->target_weight_kg, (float) $objectif->target_rate_kg_per_week, $jour),
        ]);
    }

    private static function conclusion(PeriodicReview $bilan, Goal $objectif, int $budget, ?int $visees, bool $maintenanceAdoptee, ?string $commentaire, CarbonImmutable $prochain): string
    {
        $ancien = $objectif->daily_calorie_budget;

        return implode("\n", array_filter([
            sprintf('Bilan du %s au %s.', $bilan->debut->format('d/m/Y'), $bilan->fin->format('d/m/Y')),
            $bilan->pente === null
                ? 'Pente non mesurable, pesées insuffisantes.'
                : sprintf('Pente réelle : %s kg/semaine, visée : %s kg/semaine.', Nombre::decimal($bilan->pente, 2, signe: true), Nombre::decimal($bilan->penteVisee, 2, signe: true)),
            $budget === $ancien
                ? sprintf('Budget conservé : %s kcal par jour.', Nombre::entier($ancien))
                : sprintf('Budget : %s → %s kcal par jour.', Nombre::entier($ancien), Nombre::entier($budget)),
            $visees === $objectif->calorie_target_kcal ? null : sprintf('Calories visées : %s → %s kcal par jour.', Nombre::entier((int) $objectif->calorie_target_kcal), Nombre::entier((int) $visees)),
            ...$bilan->constats(),
            $maintenanceAdoptee ? sprintf('Maintenance estimée révisée à %s kcal par jour.', Nombre::entier((int) $bilan->maintenanceObservee)) : null,
            sprintf('Prochain bilan : %s.', $prochain->format('d/m/Y')),
            filled($commentaire) ? "\n".trim((string) $commentaire) : null,
        ]));
    }
}
