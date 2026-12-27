<?php

namespace Tests\Unit;

use App\Enums\Sex;
use App\Enums\ZoneMasseGrasse;
use Laraskel\Charts\Donnees\Bande;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Seuils des zones de masse grasse selon le sexe et l'âge (FR-66).
 */
class ZoneMasseGrasseTest extends TestCase
{
    /**
     * @param  array{float, float, float}  $seuils
     */
    #[DataProvider('tranches')]
    public function test_les_seuils_suivent_le_sexe_et_la_tranche_d_age(Sex $sexe, int $age, array $seuils): void
    {
        $bandes = ZoneMasseGrasse::bandes($sexe, $age);

        $this->assertSame([null, ...$seuils], array_map(fn (Bande $bande): ?float => $bande->minimum, $bandes));
        $this->assertSame([...$seuils, null], array_map(fn (Bande $bande): ?float => $bande->maximum, $bandes));
        $this->assertSame($seuils[1], ZoneMasseGrasse::repere($sexe, $age));
    }

    /**
     * @return array<string, array{Sex, int, array{float, float, float}}>
     */
    public static function tranches(): array
    {
        return [
            'femme de 20 ans' => [Sex::Femme, 20, [21.0, 33.0, 39.0]],
            'femme de 39 ans' => [Sex::Femme, 39, [21.0, 33.0, 39.0]],
            'femme de 40 ans' => [Sex::Femme, 40, [23.0, 34.0, 40.0]],
            'femme de 59 ans' => [Sex::Femme, 59, [23.0, 34.0, 40.0]],
            'femme de 60 ans' => [Sex::Femme, 60, [24.0, 36.0, 42.0]],
            'femme de 85 ans' => [Sex::Femme, 85, [24.0, 36.0, 42.0]],
            'homme de 20 ans' => [Sex::Homme, 20, [8.0, 20.0, 25.0]],
            'homme de 39 ans' => [Sex::Homme, 39, [8.0, 20.0, 25.0]],
            'homme de 40 ans' => [Sex::Homme, 40, [11.0, 22.0, 28.0]],
            'homme de 59 ans' => [Sex::Homme, 59, [11.0, 22.0, 28.0]],
            'homme de 60 ans' => [Sex::Homme, 60, [13.0, 25.0, 30.0]],
            'homme de 85 ans' => [Sex::Homme, 85, [13.0, 25.0, 30.0]],
        ];
    }
}
