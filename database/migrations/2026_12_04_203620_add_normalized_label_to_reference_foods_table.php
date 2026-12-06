<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Normalisation figée à la date de la migration (copie de
     * `ReferenceFood::normaliser()` d'alors) : la rejouer donne toujours le même
     * résultat, même si le modèle change ensuite.
     */
    private function normaliser(string $libelle): string
    {
        return mb_strtolower(trim((string) preg_replace('/\s+/u', ' ', $libelle)));
    }

    /**
     * Libellé normalisé (minuscules, espaces réduits) : un aliment est unique
     * par utilisateur quelle que soit la casse ou les espaces saisis, et se
     * retrouve par une requête ciblée (`lower()` de SQLite ignore les accents).
     */
    public function up(): void
    {
        Schema::table('reference_foods', function (Blueprint $table) {
            $table->string('normalized_label', 150)->default('')->after('label');
        });

        DB::table('reference_foods')->orderBy('id')->select(['id', 'label'])->each(function (object $entree): void {
            DB::table('reference_foods')->where('id', $entree->id)->update(['normalized_label' => $this->normaliser($entree->label)]);
        });

        $doublons = DB::table('reference_foods')
            ->select(['user_id', 'normalized_label'])
            ->groupBy('user_id', 'normalized_label')
            ->havingRaw('count(*) > 1')
            ->get();

        if ($doublons->isNotEmpty()) {
            throw new RuntimeException(sprintf(
                'Aliments en double dans la table de référence (même nom à la casse ou aux espaces près), à fusionner ou renommer avant de relancer la migration : %s.',
                $doublons->map(fn (object $doublon): string => sprintf('utilisateur %d « %s »', $doublon->user_id, $doublon->normalized_label))->implode(', '),
            ));
        }

        Schema::table('reference_foods', function (Blueprint $table) {
            $table->unique(['user_id', 'normalized_label']);
        });
    }

    public function down(): void
    {
        Schema::table('reference_foods', function (Blueprint $table) {
            $table->dropUnique(['user_id', 'normalized_label']);
            $table->dropColumn('normalized_label');
        });
    }
};
