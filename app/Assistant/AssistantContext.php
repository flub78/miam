<?php

namespace App\Assistant;

use App\Models\AcquiredHabitChange;
use App\Models\Goal;
use App\Models\Meal;
use App\Models\MealItem;
use App\Models\ReferenceFood;
use App\Models\SuspensionPeriod;
use App\Models\User;
use App\Models\WeighIn;
use Carbon\CarbonImmutable;

/**
 * Contexte de l'utilisateur transmis à l'assistant (FR-45) : profil, objectif
 * courant et historique, dernières pesées, derniers repas, table de référence,
 * suspensions, changements d'habitudes acquis et analyse des habitudes.
 *
 * Les volumes sont bornés (`config/miam.php`, `assistant`). Les lectures
 * ciblent explicitement l'utilisateur passé, sans dépendre de l'utilisateur
 * connecté. Le journal de suivi s'y ajoutera avec le Lot 5.
 *
 * @phpstan-type Contexte array{
 *     date_du_jour: string,
 *     profil: ?array<string, mixed>,
 *     objectifs: list<array<string, mixed>>,
 *     pesees: list<array<string, mixed>>,
 *     suspensions: list<array<string, mixed>>,
 *     repas: list<array<string, mixed>>,
 *     table_reference: list<array<string, mixed>>,
 *     habitudes_acquises: list<array<string, mixed>>,
 *     analyse_des_habitudes: ?string,
 * }
 */
final readonly class AssistantContext
{
    public function __construct(
        public int $pesees,
        public int $repas,
        public int $aliments,
    ) {}

    public static function depuisConfiguration(): self
    {
        return new self(
            pesees: max(0, (int) config('miam.assistant.pesees', 30)),
            repas: max(0, (int) config('miam.assistant.repas', 30)),
            aliments: max(0, (int) config('miam.assistant.aliments', 400)),
        );
    }

    /**
     * @return Contexte
     */
    public function pour(User $utilisateur): array
    {
        return [
            'date_du_jour' => CarbonImmutable::today()->toDateString(),
            'profil' => $this->profil($utilisateur),
            'objectifs' => $this->objectifs($utilisateur),
            'pesees' => $this->pesees($utilisateur),
            'suspensions' => $this->suspensions($utilisateur),
            'repas' => $this->repas($utilisateur),
            'table_reference' => $this->tableReference($utilisateur),
            'habitudes_acquises' => $this->habitudesAcquises($utilisateur),
            'analyse_des_habitudes' => $utilisateur->habitAnalysis()->withoutGlobalScope('utilisateur_courant')->value('body'),
        ];
    }

    /**
     * Table de référence seule : ce dont l'estimation d'un repas a besoin
     * pour réutiliser les valeurs connues (FR-25).
     *
     * @return list<array<string, mixed>>
     */
    public function tableReference(User $utilisateur): array
    {
        return $utilisateur->referenceFoods()
            ->withoutGlobalScope('utilisateur_courant')
            ->latest('updated_at')
            ->latest('id')
            ->limit($this->aliments)
            ->get()
            ->sortBy('normalized_label')
            ->map(fn (ReferenceFood $aliment): array => [
                'aliment' => $aliment->label,
                'kcal_pour_100' => self::nombre($aliment->kcal_per_100),
                'kcal_par_portion' => self::nombre($aliment->kcal_per_unit),
                'portion' => $aliment->unit_label,
            ])
            ->values()
            ->all();
    }

    /**
     * @return ?array<string, mixed>
     */
    private function profil(User $utilisateur): ?array
    {
        $profil = $utilisateur->profile()->withoutGlobalScope('utilisateur_courant')->first();

        if ($profil === null) {
            return null;
        }

        return [
            'age' => $profil->birthdate->age,
            'sexe' => $profil->sex?->libelle(),
            'taille_cm' => $profil->height_cm,
            'poids_de_depart_kg' => self::nombre($profil->start_weight_kg),
            'debut_du_suivi' => $profil->start_date?->toDateString(),
            'activite' => $profil->activity_level?->libelle(),
            'contraintes_medicales' => $profil->medical_constraints,
            'allergies' => $profil->allergies,
            'preferences_alimentaires' => $profil->food_preferences,
        ];
    }

    /**
     * Tous les objectifs, du plus récent au plus ancien : le premier est en vigueur.
     *
     * @return list<array<string, mixed>>
     */
    private function objectifs(User $utilisateur): array
    {
        return $utilisateur->goals()
            ->withoutGlobalScope('utilisateur_courant')
            ->latest('effective_from')
            ->latest('id')
            ->get()
            ->map(fn (Goal $objectif): array => [
                'depuis' => $objectif->effective_from->toDateString(),
                'poids_cible_kg' => self::nombre($objectif->target_weight_kg),
                'rythme_kg_par_semaine' => self::nombre($objectif->target_rate_kg_per_week),
                'budget_kcal_par_jour' => $objectif->daily_calorie_budget,
                'proteines_g_par_jour' => $objectif->protein_target_g,
            ])
            ->all();
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function pesees(User $utilisateur): array
    {
        return $utilisateur->weighIns()
            ->withoutGlobalScope('utilisateur_courant')
            ->latest('measured_on')
            ->latest('id')
            ->limit($this->pesees)
            ->get()
            ->map(fn (WeighIn $pesee): array => array_filter([
                'date' => $pesee->measured_on->toDateString(),
                'poids_kg' => self::nombre($pesee->weight_kg),
                'masse_grasse_pct' => self::nombre($pesee->body_fat_pct),
                'masse_musculaire_pct' => self::nombre($pesee->muscle_mass_pct),
                'note' => $pesee->note,
            ], fn (mixed $valeur): bool => $valeur !== null))
            ->all();
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function suspensions(User $utilisateur): array
    {
        return $utilisateur->suspensionPeriods()
            ->withoutGlobalScope('utilisateur_courant')
            ->latest('starts_on')
            ->limit(10)
            ->get()
            ->map(fn (SuspensionPeriod $suspension): array => [
                'du' => $suspension->starts_on->toDateString(),
                'au' => $suspension->ends_on->toDateString(),
                'motif' => $suspension->reason,
            ])
            ->all();
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function repas(User $utilisateur): array
    {
        return $utilisateur->meals()
            ->withoutGlobalScope('utilisateur_courant')
            ->with('items')
            ->latest('eaten_at')
            ->latest('id')
            ->limit($this->repas)
            ->get()
            ->map(fn (Meal $repas): array => array_filter([
                'quand' => $repas->eaten_at->format('Y-m-d H:i'),
                'moment' => $repas->moment,
                'kcal' => $repas->estimated_kcal,
                'description' => $repas->description,
                'contexte' => $repas->context_tag,
                'aliments' => $repas->items->map(fn (MealItem $ligne): string => trim(sprintf(
                    '%s%s : %d kcal',
                    $ligne->label,
                    $ligne->quantity !== null ? ' ('.self::nombre($ligne->quantity).' '.$ligne->unit.')' : '',
                    $ligne->kcal,
                )))->all() ?: null,
            ], fn (mixed $valeur): bool => $valeur !== null))
            ->all();
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function habitudesAcquises(User $utilisateur): array
    {
        return $utilisateur->acquiredHabitChanges()
            ->withoutGlobalScope('utilisateur_courant')
            ->latest('changed_on')
            ->get()
            ->map(fn (AcquiredHabitChange $changement): array => [
                'depuis' => $changement->changed_on->toDateString(),
                'changement' => $changement->description,
            ])
            ->all();
    }

    /**
     * Décimal de la base (« 92.50 ») en nombre (92.5), `null` conservé.
     */
    private static function nombre(?string $valeur): ?float
    {
        return $valeur === null ? null : (float) $valeur;
    }
}
