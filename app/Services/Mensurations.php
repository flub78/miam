<?php

namespace App\Services;

use App\Enums\TypeMesure;
use App\Models\BodyMeasurement;
use App\Models\User;
use App\Models\WeighIn;
use Illuminate\Support\Collection;

/**
 * Mensurations d'un utilisateur (FR-65, FR-66), des plus anciennes aux plus
 * récentes : source commune des courbes, de l'assistant, de l'import et de
 * l'export. La masse grasse se saisit seule ou avec une pesée.
 *
 * Les lectures ciblent l'utilisateur passé, sans dépendre de l'utilisateur connecté.
 *
 * @phpstan-type Mesure array{date: string, valeur: string, note: ?string}
 */
final class Mensurations
{
    /**
     * Toutes les mesures d'un type, masses grasses des pesées comprises.
     *
     * @return Collection<int, Mesure>
     */
    public static function toutes(User $utilisateur, TypeMesure $type): Collection
    {
        $saisies = self::saisies($utilisateur, $type);

        return $type !== TypeMesure::MasseGrasse ? $saisies : self::massesGrassesDesPesees($utilisateur)
            ->concat($saisies)
            ->sortBy(fn (array $mesure): string => $mesure['date'])
            ->values();
    }

    /**
     * Mesures saisies ou importées comme mensurations, sans celles des pesées.
     *
     * @return Collection<int, Mesure>
     */
    public static function saisies(User $utilisateur, TypeMesure $type): Collection
    {
        return BodyMeasurement::query()->withoutGlobalScopes()
            ->where('user_id', $utilisateur->id)->where('kind', $type)
            ->orderBy('measured_on')->orderBy('id')->get()->toBase()
            ->map(self::depuisMesure(...));
    }

    /**
     * Masses grasses saisies avec une pesée, sans la note, qui est celle de la pesée.
     *
     * @return Collection<int, Mesure>
     */
    public static function massesGrassesDesPesees(User $utilisateur): Collection
    {
        return WeighIn::query()->withoutGlobalScopes()
            ->where('user_id', $utilisateur->id)->whereNotNull('body_fat_pct')
            ->orderBy('measured_on')->orderBy('id')->get()->toBase()
            ->map(self::depuisPesee(...));
    }

    /**
     * Moyenne de chaque jour mesuré (« AAAA-MM-JJ »), comme pour les pesées.
     *
     * @return Collection<string, float>
     */
    public static function parJour(User $utilisateur, TypeMesure $type): Collection
    {
        return self::toutes($utilisateur, $type)
            ->groupBy(fn (array $mesure): string => $mesure['date'])
            ->map(fn (Collection $duJour): float => (float) $duJour->avg(fn (array $mesure): float => (float) $mesure['valeur']));
    }

    /**
     * @return Mesure
     */
    private static function depuisMesure(BodyMeasurement $mesure): array
    {
        return ['date' => $mesure->measured_on->toDateString(), 'valeur' => (string) $mesure->value, 'note' => $mesure->note];
    }

    /**
     * @return Mesure
     */
    private static function depuisPesee(WeighIn $pesee): array
    {
        return ['date' => $pesee->measured_on->toDateString(), 'valeur' => (string) $pesee->body_fat_pct, 'note' => null];
    }
}
