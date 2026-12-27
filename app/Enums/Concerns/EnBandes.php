<?php

namespace App\Enums\Concerns;

use Laraskel\Charts\Donnees\Bande;

/**
 * Zones d'une mesure (enum avec `libelle()`, `minimum()`, `maximum()` et
 * `couleur()`) converties en bandes de fond d'un graphique.
 */
trait EnBandes
{
    /**
     * @return list<Bande>
     */
    public static function bandes(): array
    {
        return array_map(
            fn (self $zone): Bande => new Bande($zone->libelle(), $zone->minimum(), $zone->maximum(), $zone->couleur()),
            self::cases(),
        );
    }
}
