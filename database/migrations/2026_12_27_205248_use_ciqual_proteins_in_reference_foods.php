<?php

use App\Models\ReferenceFood;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Protéines pour 100 g : estimation de la table initiale, puis valeur officielle
     * de l'aliment correspondant dans la table Ciqual 2025.
     *
     * @var array<string, array{float|int, float|int}>
     */
    private const PROTEINES = [
        'Abricots (chair)' => [0.9, 0.8],
        'Boudin noir' => [11, 12.2],
        'Brioche (petite)' => [8, 8.4],
        'Cacahuètes (grillées salées)' => [26, 26.2],
        'Carottes cuites' => [0.8, 0.4],
        'Chair à saucisse' => [15, 16.9],
        'Cheddar' => [25, 24.2],
        'Chocolat au lait' => [7, 7.5],
        'Compote allégée' => [0.3, 0.2],
        'Comté' => [27, 27.2],
        'Concombre' => [0.7, 0.6],
        'Crevettes grises décortiquées (cuites)' => [21, 20.7],
        'Endive (crue)' => [1, 1.2],
        'Feta' => [14, 14.8],
        'Flocons d\'avoine' => [13, 11.4],
        'Fromage blanc 0%' => [7.5, 7.2],
        'Fromage blanc 3%' => [7.5, 7.1],
        'Fromage frais/chèvre frais' => [12, 11.7],
        'Haricots verts (cuits)' => [1.9, 2],
        'Jambon cru' => [27, 25.9],
        'Jus de pomme' => [0.1, 0.2],
        'Jus multifruit' => [0.4, 0.3],
        'Lentilles vertes cuites' => [9, 10.1],
        'Mangue' => [0.7, 0.6],
        'Maquereau' => [19, 18.1],
        'Maroilles' => [21, 20.8],
        'Mayonnaise' => [1.2, 1.3],
        'Miel' => [0.4, 0.7],
        'Morbier' => [23, 22.4],
        'Moutarde' => [7, 6.9],
        'Myrtilles' => [0.7, 0.9],
        'Œufs au plat' => [13, 14.6],
        'Œufs brouillés' => [12, 11.9],
        'Œufs durs' => [12.5, 13.5],
        'Pain d\'épices' => [4, 3.1],
        'Pain de campagne' => [8.5, 8.3],
        'Poire' => [0.4, 0.3],
        'Pomme de terre vapeur' => [1.9, 1.8],
        'Pâte de fruits' => [0.3, 1.7],
        'Pâte feuilletée (crue)' => [6, 6.3],
        'Pâté en croûte' => [12, 10],
        'Pêche (blanche)' => [0.9, 0.7],
        'Rillettes de canard' => [16, 15.3],
        'Riz blanc cuit' => [2.7, 3.3],
        'Sardines à l\'huile (égouttées)' => [24, 23.3],
        'Saucisses de Francfort' => [12, 13.7],
        'Saumon fumé' => [22, 22.2],
        'Truite fumée' => [23, 22.3],
        'Viande des Grisons' => [38, 38.9],
        'Vin rouge' => [0.1, 0.2],
    ];

    /**
     * Remplace les protéines estimées par celles de Ciqual (FR-71), dans tous les
     * comptes. Une valeur corrigée ou apprise depuis n'est pas touchée.
     */
    public function up(): void
    {
        $this->remplacer(0, 1);
    }

    public function down(): void
    {
        $this->remplacer(1, 0);
    }

    private function remplacer(int $ancienne, int $nouvelle): void
    {
        DB::transaction(function () use ($ancienne, $nouvelle): void {
            foreach (self::PROTEINES as $libelle => $valeurs) {
                DB::table('reference_foods')
                    ->where('normalized_label', ReferenceFood::normaliser($libelle))
                    ->where('protein_per_100', $valeurs[$ancienne])
                    ->update(['protein_per_100' => $valeurs[$nouvelle]]);
            }
        });
    }
};
