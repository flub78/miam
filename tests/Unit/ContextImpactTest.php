<?php

namespace Tests\Unit;

use App\Models\Meal;
use App\Services\ContextImpact;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Tests\TestCase;

/**
 * Fréquence et impact calorique des repas par contexte (FR-50).
 */
class ContextImpactTest extends TestCase
{
    private function repas(string $instant, int $kcal, ?string $contexte = null): Meal
    {
        return new Meal(['eaten_at' => $instant, 'estimated_kcal' => $kcal, 'context_tag' => $contexte]);
    }

    public function test_les_repas_sont_agreges_par_contexte_et_compares_aux_repas_sans_contexte(): void
    {
        $repas = collect([
            $this->repas('2026-11-10 20:00', 1400, 'repas amis'),
            $this->repas('2026-11-24 20:00', 1200, 'repas amis'),
            $this->repas('2026-11-15 12:00', 900, 'aéroclub'),
            $this->repas('2026-11-20 12:00', 600),
            $this->repas('2026-11-21 12:00', 800),
        ]);

        $lignes = ContextImpact::parContexte($repas, CarbonImmutable::parse('2026-11-01'), CarbonImmutable::parse('2026-11-28'));

        $this->assertSame(['repas amis', 'aéroclub', ContextImpact::SANS_CONTEXTE], array_column($lignes, 'contexte'));
        $this->assertSame(['contexte' => 'repas amis', 'repas' => 2, 'par_semaine' => 0.5, 'total_kcal' => 2600, 'moyenne_kcal' => 1300, 'ecart_moyen' => 600], $lignes[ContextImpact::cle('repas amis')]);
        $this->assertSame(200, $lignes[ContextImpact::cle('aéroclub')]['ecart_moyen']);
        $this->assertSame(700, $lignes[ContextImpact::cle(null)]['moyenne_kcal']);
        $this->assertNull($lignes[ContextImpact::cle(null)]['ecart_moyen']);
    }

    public function test_un_contexte_nomme_comme_la_ligne_des_repas_sans_contexte_garde_sa_ligne(): void
    {
        $repas = collect([
            $this->repas('2026-11-10 20:00', 1400, ContextImpact::SANS_CONTEXTE),
            $this->repas('2026-11-20 12:00', 600),
        ]);

        $lignes = ContextImpact::parContexte($repas, CarbonImmutable::parse('2026-11-01'), CarbonImmutable::parse('2026-11-28'));

        $this->assertCount(2, $lignes);
        $this->assertSame(1400, $lignes[ContextImpact::cle(ContextImpact::SANS_CONTEXTE)]['total_kcal']);
        $this->assertSame(800, $lignes[ContextImpact::cle(ContextImpact::SANS_CONTEXTE)]['ecart_moyen']);
        $this->assertSame(600, $lignes[ContextImpact::cle(null)]['total_kcal']);
    }

    public function test_seuls_les_repas_de_la_periode_sont_comptes(): void
    {
        $repas = collect([
            $this->repas('2026-10-31 20:00', 2000, 'repas amis'),
            $this->repas('2026-11-05 20:00', 1000, 'repas amis'),
            $this->repas('2026-11-29 08:00', 500, 'repas amis'),
        ]);

        $lignes = ContextImpact::parContexte($repas, CarbonImmutable::parse('2026-11-01'), CarbonImmutable::parse('2026-11-28'));

        $this->assertSame(1, $lignes[ContextImpact::cle('repas amis')]['repas']);
        $this->assertSame(1000, $lignes[ContextImpact::cle('repas amis')]['total_kcal']);
        $this->assertNull($lignes[ContextImpact::cle('repas amis')]['ecart_moyen'], 'sans repas sans contexte, pas de référence');
    }

    public function test_aucune_ligne_sans_repas_sur_la_periode(): void
    {
        $this->assertSame([], ContextImpact::parContexte(new Collection, null, CarbonImmutable::parse('2026-11-28')));
    }
}
