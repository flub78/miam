<?php

namespace App\Services;

use App\Enums\TypeHistorique;
use App\Models\Meal;
use App\Models\User;
use App\Models\WeighIn;
use Illuminate\Database\Eloquent\Builder;
use RuntimeException;

/**
 * Export des pesées et des repas au format `pdp` (FR-63), relisible par
 * {@see ImportHistorique} sans perte ni doublon sur les colonnes du format.
 */
final class ExportHistorique
{
    public static function nombre(User $utilisateur, TypeHistorique $type): int
    {
        return $type === TypeHistorique::Pesees ? self::pesees($utilisateur)->count() : self::repas($utilisateur)->count();
    }

    public static function csv(User $utilisateur, TypeHistorique $type): string
    {
        $lignes = $type === TypeHistorique::Pesees
            ? self::pesees($utilisateur)->get()->map(fn (WeighIn $pesee): array => [
                $pesee->measured_on->toDateString(),
                $pesee->weight_kg,
                $pesee->note,
            ])
            : self::repas($utilisateur)->get()->map(fn (Meal $repas): array => [
                $repas->eaten_at->toDateString(),
                // `pdp` écrit les moments usuels en minuscules
                in_array($repas->moment, Meal::MOMENTS, true) ? mb_strtolower($repas->moment) : $repas->moment,
                $repas->description,
                $repas->estimated_kcal,
                $repas->protein_g,
                $repas->note,
            ]);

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
     * @return Builder<WeighIn>
     */
    private static function pesees(User $utilisateur): Builder
    {
        return WeighIn::query()->withoutGlobalScopes()->where('user_id', $utilisateur->id)->orderBy('measured_on')->orderBy('id');
    }

    /**
     * @return Builder<Meal>
     */
    private static function repas(User $utilisateur): Builder
    {
        return Meal::query()->withoutGlobalScopes()->where('user_id', $utilisateur->id)->orderBy('eaten_at')->orderBy('id');
    }
}
