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
            TypeHistorique::ToursDeTaille => Mensurations::toutes($utilisateur, TypeMesure::TourDeTaille)->map(self::ligneMesure(...)),
            TypeHistorique::MassesGrasses => Mensurations::toutes($utilisateur, TypeMesure::MasseGrasse)->map(self::ligneMesure(...)),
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
     * Une mensuration de {@see Mensurations} dans les colonnes du format.
     *
     * @param  array{date: string, valeur: string, note: ?string}  $mesure
     * @return list<string|null>
     */
    public static function ligneMesure(array $mesure): array
    {
        return [$mesure['date'], $mesure['valeur'], $mesure['note']];
    }

    /**
     * @return Builder<WeighIn>
     */
    private static function pesees(User $utilisateur): Builder
    {
        return WeighIn::query()->withoutGlobalScopes()->where('user_id', $utilisateur->id)->orderBy('measured_on')->orderBy('id');
    }
}
