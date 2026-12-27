<?php

namespace App\Services;

use App\Enums\TypeHistorique;
use App\Enums\TypeMesure;
use App\Models\BodyMeasurement;
use App\Models\Meal;
use App\Models\User;
use App\Models\WeighIn;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use RuntimeException;

/**
 * Export de l'historique au format `pdp` (FR-63), relisible par
 * {@see ImportHistorique} sans perte ni doublon sur les colonnes du format.
 */
final class ExportHistorique
{
    /**
     * Contenu du fichier, `null` s'il n'y a rien à exporter.
     */
    public static function csv(User $utilisateur, TypeHistorique $type): ?string
    {
        $lignes = self::lignes($utilisateur, $type);

        if ($lignes->isEmpty()) {
            return null;
        }

        $flux = fopen('php://temp', 'r+') ?: throw new RuntimeException('Écriture du fichier d\'export impossible.');

        foreach ([$type->colonnes(), ...$lignes->all()] as $ligne) {
            fputcsv($flux, $ligne, ',', '"', '');
        }

        rewind($flux);
        $csv = (string) stream_get_contents($flux);
        fclose($flux);

        return $csv;
    }

    /**
     * Lignes du fichier, de la plus ancienne à la plus récente.
     *
     * @return Collection<int, list<string|int|null>>
     */
    public static function lignes(User $utilisateur, TypeHistorique $type): Collection
    {
        return match ($type) {
            TypeHistorique::Pesees => self::pesees($utilisateur)->get()->toBase()->map(self::ligne(...)),
            TypeHistorique::Repas => Meal::query()->withoutGlobalScopes()->where('user_id', $utilisateur->id)->orderBy('eaten_at')->orderBy('id')->get()->toBase()->map(self::ligne(...)),
            TypeHistorique::ToursDeTaille => self::mesures($utilisateur, TypeMesure::TourDeTaille),
            TypeHistorique::MassesGrasses => self::massesGrassesDesPesees($utilisateur)
                ->concat(self::mesures($utilisateur, TypeMesure::MasseGrasse))
                ->sortBy(fn (array $ligne): string => (string) $ligne[0])
                ->values(),
        };
    }

    /**
     * Une donnée dans les colonnes du format.
     *
     * @return list<string|int|null>
     */
    public static function ligne(WeighIn|Meal|BodyMeasurement $modele): array
    {
        return match (true) {
            $modele instanceof WeighIn => [$modele->measured_on->toDateString(), $modele->weight_kg, $modele->note],
            $modele instanceof BodyMeasurement => [$modele->measured_on->toDateString(), $modele->value, $modele->note],
            $modele instanceof Meal => [
                $modele->eaten_at->toDateString(),
                // `pdp` écrit les moments usuels en minuscules
                in_array($modele->moment, Meal::MOMENTS, true) ? mb_strtolower($modele->moment) : $modele->moment,
                $modele->description,
                $modele->estimated_kcal,
                $modele->protein_g,
                $modele->note,
            ],
        };
    }

    /**
     * @return Collection<int, list<string|int|null>>
     */
    public static function mesures(User $utilisateur, TypeMesure $type): Collection
    {
        return BodyMeasurement::query()->withoutGlobalScopes()
            ->where('user_id', $utilisateur->id)->where('kind', $type)
            ->orderBy('measured_on')->orderBy('id')->get()->toBase()
            ->map(self::ligne(...));
    }

    /**
     * Masses grasses saisies avec une pesée ; la note de la pesée est déjà dans
     * `weight.csv`.
     *
     * @return Collection<int, list<string|int|null>>
     */
    public static function massesGrassesDesPesees(User $utilisateur): Collection
    {
        return self::pesees($utilisateur)->whereNotNull('body_fat_pct')->get()->toBase()
            ->map(self::ligneMasseGrasse(...));
    }

    /**
     * @return list<string|int|null>
     */
    private static function ligneMasseGrasse(WeighIn $pesee): array
    {
        return [$pesee->measured_on->toDateString(), $pesee->body_fat_pct, null];
    }

    /**
     * @return Builder<WeighIn>
     */
    private static function pesees(User $utilisateur): Builder
    {
        return WeighIn::query()->withoutGlobalScopes()->where('user_id', $utilisateur->id)->orderBy('measured_on')->orderBy('id');
    }
}
