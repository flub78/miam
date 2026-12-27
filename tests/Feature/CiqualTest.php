<?php

namespace Tests\Feature;

use App\Services\Ciqual;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * Table officielle Ciqual (FR-71) : recherche par nom et correspondance sûre.
 */
class CiqualTest extends TestCase
{
    public function test_la_recherche_ignore_accents_et_pluriels_et_classe_l_aliment_avant_ses_derives(): void
    {
        $noms = fn (string $texte): array => array_column(Ciqual::chercher($texte), 'nom');

        $this->assertSame('Banane, chair sans peau, crue', $noms('bananes')[0]);
        $this->assertSame('Comté', $noms('comte')[0]);
        $this->assertStringStartsWith('Riz', $noms('riz')[0]);
        $this->assertStringStartsWith('Pâtes', $noms('pâtes cuites')[0]);
        $this->assertContains('Pâtes sèches, standard, cuites, sans sel ajouté', $noms('pâtes cuites'));
        $this->assertSame([], $noms('zzz'));
        $this->assertSame([], $noms(' 12 '));
    }

    #[DataProvider('correspondances')]
    public function test_une_correspondance_n_est_retenue_que_si_elle_est_sure(string $libelle, float $kcal, ?string $attendu): void
    {
        $this->assertSame($attendu, Ciqual::correspondance($libelle, $kcal)['nom'] ?? null);
    }

    /**
     * @return array<string, array{string, float, ?string}>
     */
    public static function correspondances(): array
    {
        return [
            'même aliment' => ['Riz blanc cuit', 130, 'Riz blanc, cuit, sans sel ajouté'],
            'ligature et pluriel' => ['Œufs durs', 142, 'Oeuf dur'],
            'calories trop différentes' => ['Riz blanc cuit', 350, null],
            'cru au lieu de cuit' => ['Épinards (hachés, cuits)', 28, null],
            'conserve au lieu de cru' => ['Tomates (crues)', 22.6, null],
            'transformation non nommée' => ['Banane', 365, null],
            'mot sans équivalent' => ['Comté de Mamie', 413, null],
            'nom trop vague' => ['cuit', 130, null],
        ];
    }

    public function test_un_aliment_se_retrouve_par_son_code(): void
    {
        $this->assertSame(['code' => '9811', 'nom' => 'Pâtes sèches, standard, cuites, sans sel ajouté', 'kcal' => 167.0, 'proteines' => 6.7], Ciqual::parCode('9811'));
        $this->assertNull(Ciqual::parCode('0'));
    }
}
