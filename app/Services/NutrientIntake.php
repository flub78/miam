<?php

namespace App\Services;

use App\Enums\Nutriment;
use App\Models\Meal;
use App\Models\ReferenceFood;
use App\Models\SuspensionPeriod;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Support\Collection;

/**
 * Un nutriment consommé (FR-68, FR-85) : total d'un jour et moyenne d'une période.
 *
 * Seule la moyenne se compare à un objectif. La valeur d'un repas enregistré
 * sans elle est estimée d'après ses aliments ({@see NutrientEstimator}, FR-72, FR-84)
 * et comptée à part. Un jour dont un repas ne peut pas l'être est « incomplet » :
 * il est exclu de la moyenne, qu'il baisserait à tort. Les jours de suspension sont ignorés (FR-61).
 */
final class NutrientIntake
{
    /**
     * Jours terminés sur lesquels porte la moyenne affichée.
     */
    public const JOURS_MOYENNE = 7;

    /**
     * Jours complets sans lesquels une moyenne n'est pas comparée à l'objectif.
     */
    public const JOURS_POUR_JUGER = 4;

    /**
     * Colonnes d'un repas nécessaires au calcul.
     */
    public const COLONNES = ['id', 'user_id', 'eaten_at', 'description', 'estimated_kcal', 'protein_g'];

    /**
     * @var array<string, array{total: float, estimes: int, incomplets: int}> date Y-m-d => grammes, repas estimés et repas sans valeur
     */
    private array $parJour;

    /**
     * @param  Collection<int, Meal>  $repas
     * @param  Collection<int, SuspensionPeriod>  $suspensions
     * @param  ?NutrientEstimator  $estimateur  celui du même nutriment ; sans lui, un repas sans valeur n'est pas estimé
     */
    public function __construct(Collection $repas, Collection $suspensions, ?NutrientEstimator $estimateur = null, private readonly Nutriment $nutriment = Nutriment::Proteines)
    {
        // seules les protéines ont un total sur le repas ; les autres se lisent dans ses aliments
        $aDetailler = $nutriment === Nutriment::Proteines ? ($estimateur === null ? new Collection : $repas->whereNull('protein_g')) : $repas;
        (new EloquentCollection($aDetailler))->loadMissing('items');

        $this->parJour = $repas
            ->reject(fn (Meal $unRepas): bool => $suspensions->contains(fn (SuspensionPeriod $suspension): bool => $suspension->couvre($unRepas->eaten_at)))
            ->groupBy(fn (Meal $unRepas): string => $unRepas->eaten_at->toDateString())
            ->map(function (Collection $duJour) use ($estimateur): array {
                $total = 0.0;
                $estimes = 0;
                $incomplets = 0;

                foreach ($duJour as $unRepas) {
                    $note = $this->note($unRepas);
                    $estime = $note === null ? $estimateur?->estimer($unRepas) : null;
                    $estimes += $estime === null ? 0 : 1;
                    $incomplets += $note === null && $estime === null ? 1 : 0;
                    $total += $note ?? $estime ?? $this->auMoins($unRepas);
                }

                return ['total' => round($total, 1), 'estimes' => $estimes, 'incomplets' => $incomplets];
            })
            ->all();
    }

    /**
     * Valeur notée du repas, `null` si elle manque, fût-ce pour un seul aliment.
     */
    private function note(Meal $repas): ?float
    {
        if ($this->nutriment === Nutriment::Proteines) {
            return $repas->protein_g === null ? null : (float) $repas->protein_g;
        }

        $champ = $this->nutriment->champ();

        return $repas->items->isEmpty() || $repas->items->contains($champ, null) ? null : (float) $repas->items->sum($champ);
    }

    /**
     * Ce qu'apportent les seuls aliments connus d'un repas incomplet : un minimum,
     * qui compte dans le total du jour mais jamais dans une moyenne.
     */
    private function auMoins(Meal $repas): float
    {
        return $this->nutriment === Nutriment::Proteines ? 0.0 : (float) $repas->items->sum($this->nutriment->champ());
    }

    /**
     * Chaque nutriment de l'utilisateur connecté : le jour, suspension ou non, et la
     * période de la moyenne. Les repas et la table ne sont lus qu'une fois.
     *
     * @return array<value-of<Nutriment>, array{jour: array{total: float, estimes: int, incomplets: int}, periode: self}>
     */
    public static function parNutriment(CarbonInterface $aujourdhui): array
    {
        $jour = CarbonImmutable::parse($aujourdhui->toDateString());
        $repas = Meal::query()->with('items')->whereBetween('eaten_at', [$jour->subDays(self::JOURS_MOYENNE), $jour->endOfDay()])->get(self::COLONNES);
        $duJour = $repas->filter(fn (Meal $unRepas): bool => $unRepas->eaten_at->isSameDay($jour));
        $suspensions = SuspensionPeriod::query()->get();
        $table = ReferenceFood::query()->get();
        $apports = [];

        foreach (Nutriment::cases() as $nutriment) {
            $estimateur = new NutrientEstimator($table, $nutriment);
            $apports[$nutriment->value] = [
                'jour' => (new self($duJour, new Collection, $estimateur, $nutriment))->duJour($jour),
                'periode' => new self($repas, $suspensions, $estimateur, $nutriment),
            ];
        }

        return $apports;
    }

    /**
     * Protéines de l'utilisateur connecté, aujourd'hui et sur la période de la moyenne.
     */
    public static function utilisateurCourant(CarbonInterface $aujourdhui): self
    {
        $jour = CarbonImmutable::parse($aujourdhui->toDateString());

        return new self(
            Meal::query()
                ->whereBetween('eaten_at', [$jour->subDays(self::JOURS_MOYENNE), $jour->endOfDay()])
                ->get(self::COLONNES),
            SuspensionPeriod::query()->get(),
            new NutrientEstimator(ReferenceFood::query()->get()),
        );
    }

    /**
     * @return array{total: float, estimes: int, incomplets: int} grammes du jour, nombre de repas estimés et de repas sans valeur
     */
    public function duJour(CarbonInterface $jour): array
    {
        return $this->parJour[$jour->toDateString()] ?? ['total' => 0.0, 'estimes' => 0, 'incomplets' => 0];
    }

    /**
     * Protéines d'un jour de l'utilisateur connecté, suspension ou non : elles
     * accompagnent les calories du jour, qui en tiennent compte aussi.
     *
     * @return array{total: float, estimes: int, incomplets: int}
     */
    public static function consommees(CarbonInterface $jour): array
    {
        $debut = CarbonImmutable::parse($jour->toDateString());

        return (new self(
            Meal::query()->whereBetween('eaten_at', [$debut, $debut->endOfDay()])->get(self::COLONNES),
            new Collection,
            new NutrientEstimator(ReferenceFood::query()->get()),
        ))->duJour($debut);
    }

    /**
     * Ce qui rend le total d'un jour incertain, en clair ; chaîne vide sinon.
     *
     * @param  array{total: float, estimes: int, incomplets: int}  $duJour
     */
    public static function reserves(array $duJour): string
    {
        return implode(' ', array_filter([
            $duJour['estimes'] === 0 ? null : sprintf('Dont %d repas estimé(s) d\'après les aliments.', $duJour['estimes']),
            $duJour['incomplets'] === 0 ? null : sprintf('%d repas sans protéines, non estimable(s).', $duJour['incomplets']),
        ]));
    }

    /**
     * Moyenne des jours complets, du premier au dernier jour inclus ; `estimes`
     * compte ceux dont un repas au moins est estimé.
     *
     * @return array{moyenne: ?int, complets: int, estimes: int, incomplets: int} `moyenne` est `null` sans jour complet
     */
    public function moyenne(CarbonInterface $premier, CarbonInterface $dernier): array
    {
        $jours = array_filter(
            $this->parJour,
            fn (string $jour): bool => $jour >= $premier->toDateString() && $jour <= $dernier->toDateString(),
            ARRAY_FILTER_USE_KEY,
        );
        $complets = array_filter($jours, fn (array $jour): bool => $jour['incomplets'] === 0);

        return [
            'moyenne' => $complets === [] ? null : (int) round(array_sum(array_column($complets, 'total')) / count($complets)),
            'complets' => count($complets),
            'estimes' => count(array_filter($complets, fn (array $jour): bool => $jour['estimes'] > 0)),
            'incomplets' => count($jours) - count($complets),
        ];
    }

    /**
     * Moyenne des {@see self::JOURS_MOYENNE} derniers jours terminés.
     *
     * @return array{moyenne: ?int, complets: int, estimes: int, incomplets: int}
     */
    public function moyenneRecente(CarbonInterface $aujourdhui): array
    {
        $jour = CarbonImmutable::parse($aujourdhui->toDateString());

        return $this->moyenne($jour->subDays(self::JOURS_MOYENNE), $jour->subDay());
    }
}
