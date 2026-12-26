<?php

namespace Tests\Unit;

use App\Models\SuspensionPeriod;
use App\Services\LoggingRegularity;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Tests\TestCase;

/**
 * Régularité de saisie (FR-48, FR-51), au 1er décembre 2026.
 */
class LoggingRegularityTest extends TestCase
{
    /**
     * Trois repas par jour pour les reculs donnés (en jours), une pesée tous les deux jours.
     *
     * @param  list<int>  $reculs
     * @param  list<array{string, string}>  $suspensions
     */
    private function regularite(array $reculs, array $suspensions = []): LoggingRegularity
    {
        $jour = fn (int $recul): CarbonImmutable => $this->aujourdhui()->subDays($recul)->setTime(12, 0);

        return new LoggingRegularity(
            Collection::make($reculs)->filter(fn (int $recul): bool => $recul % 2 === 0)->map($jour)->values(),
            Collection::make([...$reculs, ...$reculs, ...$reculs])->map($jour),
            Collection::make($suspensions)->map(fn (array $dates): SuspensionPeriod => new SuspensionPeriod(['starts_on' => $dates[0], 'ends_on' => $dates[1], 'reason' => 'Voyage'])),
        );
    }

    private function aujourdhui(): CarbonImmutable
    {
        return CarbonImmutable::parse('2026-12-01');
    }

    public function test_les_comptes_portent_sur_les_7_jours_finissant_au_jour_inclus(): void
    {
        $this->assertSame(['pesees' => 4, 'repas' => 21], $this->regularite(range(0, 20))->comptes($this->aujourdhui()));
        $this->assertSame(['pesees' => 0, 'repas' => 0], $this->regularite([7, 8])->comptes($this->aujourdhui()));
    }

    public function test_un_suivi_regulier_ne_declenche_rien(): void
    {
        $evolution = $this->regularite(range(1, 35))->evolution($this->aujourdhui());

        $this->assertSame(['habitude' => 21.0, 'baisse' => false], $evolution['repas']);
        $this->assertFalse($evolution['pesees']['baisse']);
    }

    public function test_une_baisse_marquee_est_signalee(): void
    {
        $evolution = $this->regularite([1, 2, ...range(8, 35)])->evolution($this->aujourdhui());

        $this->assertTrue($evolution['repas']['baisse']);
        $this->assertTrue($evolution['pesees']['baisse']);
    }

    public function test_un_debut_de_suivi_n_a_pas_encore_d_habitude(): void
    {
        $this->assertSame(['habitude' => null, 'baisse' => false], $this->regularite(range(1, 10))->evolution($this->aujourdhui())['repas']);
        $this->assertSame(['habitude' => null, 'baisse' => false], $this->regularite([])->evolution($this->aujourdhui())['repas']);
    }

    public function test_une_suspension_neutralise_la_baisse_pendant_et_apres(): void
    {
        // voyage du 23 au 30 novembre, sans saisie
        $apres = $this->regularite(range(9, 40), [['2026-11-23', '2026-11-30']]);
        $pendant = $this->regularite([1, ...range(9, 40)], [['2026-12-01', '2026-12-05']]);

        $this->assertFalse($apres->evolution($this->aujourdhui())['repas']['baisse']);
        $this->assertFalse($pendant->evolution($this->aujourdhui())['repas']['baisse']);
        $this->assertTrue($this->regularite(range(9, 40))->evolution($this->aujourdhui())['repas']['baisse'], 'sans suspension, la même absence est une baisse');
    }
}
