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
        $this->assertStringStartsWith('Pâtes', $noms('pates cuites')[0]);
        $this->assertContains('Pâtes sèches, standard, cuites, sans sel ajouté', $noms('pates cuites'));
        $this->assertSame('Oeuf cru', $noms('œuf')[0]);
        $this->assertSame("Huile d'olive vierge extra", $noms("huile d'olive")[0]);
        $this->assertSame([], $noms('zzz'));
        $this->assertSame([], $noms(' 12 '));
    }

    public function test_la_recherche_tient_compte_des_pourcentages(): void
    {
        $this->assertStringContainsString('0% MG', Ciqual::chercher('yaourt 0%')[0]['nom']);
        $this->assertStringContainsString('5% MG', Ciqual::chercher('steak haché 5 %')[0]['nom']);
    }

    #[DataProvider('correspondances')]
    public function test_une_correspondance_n_est_retenue_que_si_elle_est_sure(string $libelle, float $kcal, ?float $proteines, ?string $attendu): void
    {
        $this->assertSame($attendu, Ciqual::correspondance($libelle, $kcal, $proteines)['nom'] ?? null);
    }

    /**
     * @return array<string, array{string, float, ?float, ?string}>
     */
    public static function correspondances(): array
    {
        return [
            'même aliment' => ['Riz blanc cuit', 130, null, 'Riz blanc, cuit, sans sel ajouté'],
            'ligature et pluriel' => ['Œufs durs', 142, null, 'Oeuf dur'],
            'calories trop différentes' => ['Riz blanc cuit', 350, null, null],
            'cru au lieu de cuit' => ['Épinards (hachés, cuits)', 28, null, null],
            'conserve au lieu de cru' => ['Pois chiches crus', 122, null, null],
            'transformation non nommée' => ['Banane', 365, null, null],
            'mot sans équivalent' => ['Comté de Mamie', 413, null, null],
            'protéines trop différentes' => ['Riz blanc cuit', 130, 12, null],
            'même mots, autre aliment' => ['Blanc de poulet', 120, 21, null],
            'morceaux aux valeurs différentes' => ['Bœuf', 200, 26, null],
            'autre taux de matière grasse' => ['Fromage blanc 8%', 48, 7, null],
            'même taux' => ['Fromage blanc 0%', 45, 7.5, 'Fromage blanc, nature, 0% MG'],
            'précision absente du libellé' => ['Amandes', 600, 21, 'Amande, avec peau, sans sel ajouté'],
            'cru par défaut, à valeurs proches' => ['Tomates', 18, 0.9, 'Tomate sans précision, crue (aliment moyen)'],
            'nom trop vague' => ['cuit', 130, null, null],
        ];
    }

    public function test_un_aliment_se_retrouve_par_son_code(): void
    {
        $this->assertSame(['code' => '9811', 'nom' => 'Pâtes sèches, standard, cuites, sans sel ajouté', 'kcal' => 167.0, 'proteines' => 6.7, 'glucides' => 31.4, 'lipides' => 1.1, 'fibres' => 2.2], Ciqual::parCode('9811'));
        $this->assertNull(Ciqual::parCode('0'));
    }

    public function test_un_nom_trop_long_reste_distinct_une_fois_coupe(): void
    {
        $longs = array_filter(array_map(Ciqual::nomEnregistrable(...), Ciqual::chercher('spécialité de fruits', 100)), fn (string $nom): bool => str_contains($nom, '… ('));

        $this->assertGreaterThan(1, count($longs));
        $this->assertSame($longs, array_unique($longs));
        $this->assertLessThanOrEqual(150, max(array_map(mb_strlen(...), $longs)));
        $this->assertSame('Comté', Ciqual::nomEnregistrable(Ciqual::chercher('comté')[0]));
    }

    /*
     * Scénario: Mettre à jour la table officielle
     *   Étant donné les fichiers publiés par l'Anses
     *   Quand l'administrateur en tire la table de l'application
     *   Alors les aliments sans calories ou sans protéines, et ceux des bébés, sont omis
     *   Et une trace ou une teneur sous un demi-gramme compte pour zéro
     *   Mais une teneur absente, ou dont seul un seuil plus élevé est connu, reste inconnue
     */
    public function test_l_extrait_se_regenere_depuis_les_fichiers_de_l_anses(): void
    {
        $dossier = sys_get_temp_dir().'/ciqual-'.uniqid();
        mkdir($dossier);

        try {
            $this->artisan('miam:extraire-ciqual', ['dossier' => $dossier])->expectsOutputToContain('doit contenir un seul fichier alim_')->assertFailed();

            $aliment = fn (string $code, string $nom, string $groupe): string => "<ALIM>\n<alim_code> {$code} </alim_code>\n<alim_nom_fr> {$nom} </alim_nom_fr>\n<alim_grp_code> {$groupe} </alim_grp_code>\n</ALIM>\n";
            $teneur = fn (string $code, string $constituant, string $valeur): string => "<COMPO>\n<alim_code> {$code} </alim_code>\n<const_code> {$constituant} </const_code>\n<teneur> {$valeur} </teneur>\n</COMPO>\n";
            file_put_contents($dossier.'/alim_2030_01_01.xml', $aliment('2', 'Riz &amp; lait', '03').$aliment('1', 'Huile', '09').$aliment('3', 'Petit pot', '11').$aliment('4', 'Sans valeur', '03'));
            file_put_contents($dossier.'/compo_2030_01_01.xml', $teneur('2', '328', '120,44').$teneur('2', '25003', '3,25').$teneur('2', '400', '9')
                .$teneur('1', '328', '900').$teneur('1', '25003', 'traces').$teneur('3', '328', '50').$teneur('3', '25003', '1').$teneur('4', '328', '-').$teneur('4', '25003', '1')
                .$teneur('2', '31000', '22,16').$teneur('2', '40000', '&lt; 0,5').$teneur('2', '34100', '&lt; 3').$teneur('1', '31000', 'traces').$teneur('1', '40000', '99,9').$teneur('1', '34100', '-'));

            $this->artisan('miam:extraire-ciqual', ['dossier' => $dossier, '--sortie' => $dossier.'/extrait.csv'])->assertSuccessful();

            $this->assertSame("code,nom,kcal_100,proteines_100,glucides_100,lipides_100,fibres_100\n1,Huile,900,0,0,99.9,\n2,\"Riz & lait\",120.4,3.3,22.2,0,\n", file_get_contents($dossier.'/extrait.csv'));
        } finally {
            array_map(unlink(...), glob($dossier.'/*') ?: []);
            rmdir($dossier);
        }
    }
}
