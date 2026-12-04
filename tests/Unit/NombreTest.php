<?php

namespace Tests\Unit;

use App\Services\Nombre;
use PHPUnit\Framework\TestCase;

/**
 * Formatage des nombres entiers à la française (« 1 234 »).
 */
class NombreTest extends TestCase
{
    public function test_un_entier_est_groupe_par_milliers_et_arrondi(): void
    {
        $this->assertSame('1 234', Nombre::entier(1234));
        $this->assertSame('-12 500', Nombre::entier(-12500));
        $this->assertSame('900 000', Nombre::entier(899999.6));
    }

    public function test_le_signe_plus_est_ajoute_sur_demande_aux_valeurs_positives(): void
    {
        $this->assertSame('+600', Nombre::entier(600, signe: true));
        $this->assertSame('0', Nombre::entier(0, signe: true));
        $this->assertSame('-200', Nombre::entier(-200, signe: true));
    }
}
