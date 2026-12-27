<?php

namespace Tests\Feature;

use App\Enums\TypeHistorique;
use App\Exceptions\FichierRefuse;
use App\Filament\App\Pages\ImportExport;
use App\Models\BodyMeasurement;
use App\Models\ImportBatch;
use App\Models\Meal;
use App\Models\User;
use App\Models\WeighIn;
use App\Services\ExportHistorique;
use App\Services\ImportHistorique;
use Filament\Notifications\Notification;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * Import et export de l'historique au format `pdp` (FR-56 à FR-58, FR-63).
 */
class ImportExportTest extends TestCase
{
    private const REPAS = "date,meal,description,calories_est,protein_g,notes\n";

    private User $utilisateur;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-12-20 10:00');
        $this->utilisateur = User::factory()->create();
        $this->actingAs($this->utilisateur);
    }

    private function importer(string $contenu, string $nom = 'fichier.csv'): ImportBatch
    {
        return ImportHistorique::importer($this->utilisateur, $contenu, $nom);
    }

    /**
     * @param  array{int, int, int, int}  $attendu  lues, importées, déjà présentes, rejetées
     */
    private function assertBilan(array $attendu, ImportBatch $rapport): void
    {
        $this->assertSame($attendu, [$rapport->rows_total, $rapport->rows_imported, $rapport->rows_skipped, $rapport->rows_rejected]);
    }

    public function test_l_utilisateur_importe_ses_repas_depuis_la_page_et_lit_les_rejets(): void
    {
        $this->get('/app/import-export')->assertOk()->assertSee('Importer un historique');
        $csv = self::REPAS."2026-08-31,déjeuner,\"poulet, riz\",650,42.5,maison\n,dîner,soupe,200,,\n";

        Livewire::test(ImportExport::class)
            ->set('data.fichier', UploadedFile::fake()->createWithContent('food.csv', $csv))
            ->assertHasNoFormErrors()
            ->assertNotified('Import terminé, des lignes sont à corriger')
            ->assertSee('Ligne 3')
            ->assertSee('Date manquante')
            ->assertSee(',dîner,soupe,200,,')
            ->assertSet('data.fichier', [])
            ->assertSet('depots', 1);

        $repas = Meal::sole();
        $this->assertSame($this->utilisateur->id, $repas->user_id);
        $this->assertSame('2026-08-31 12:30', $repas->eaten_at->format('Y-m-d H:i'));
        $this->assertSame(['Déjeuner', 'poulet, riz', 650, '42.5', 'maison'], [$repas->moment, $repas->description, $repas->estimated_kcal, $repas->protein_g, $repas->note]);
        $this->assertBilan([2, 1, 0, 1], ImportBatch::sole());
    }

    public function test_un_fichier_non_reconnu_est_refuse_sans_rien_importer(): void
    {
        Livewire::test(ImportExport::class)
            ->set('data.fichier', UploadedFile::fake()->createWithContent('pas.csv', "date,pas\n2026-08-31,9500\n"))
            ->assertNotified('Fichier refusé, rien n\'a été importé');

        $this->assertSame(0, ImportBatch::count());
    }

    /**
     * La clé de la zone change après chaque fichier : sans cela, elle garde
     * l'ancien fichier et le dépôt suivant est perdu.
     */
    public function test_un_fichier_invalide_est_refuse_et_le_suivant_est_importe(): void
    {
        Livewire::test(ImportExport::class)
            ->assertSeeHtml('wire:key="depot-0"')
            ->set('data.fichier', UploadedFile::fake()->image('photo.png'))
            ->assertNotified(Notification::make()->danger()->persistent()
                ->title('Fichier refusé, rien n\'a été importé')
                ->body('Ce fichier est vide, n\'est pas un CSV ou dépasse 2 Mo. Vérifiez-le, puis déposez-le à nouveau.'))
            ->assertSet('data.fichier', [])
            ->assertSeeHtml('wire:key="depot-1"')
            ->set('data.fichier', UploadedFile::fake()->createWithContent('waist.csv', "date,waist_cm,notes\n2026-08-31,95,\n"))
            ->assertNotified('Import terminé')
            ->assertSeeHtml('wire:key="depot-2"')
            ->set('data.fichier', UploadedFile::fake()->createWithContent('weight.csv', "date,weight_kg,notes\n2026-08-31,84.3,\n"))
            ->assertNotified('Import terminé');

        $this->assertSame(['waist.csv', 'weight.csv'], ImportBatch::query()->orderBy('id')->pluck('source_filename')->all());
    }

    public function test_une_colonne_inconnue_est_signalee_plutot_que_perdue(): void
    {
        $this->expectException(FichierRefuse::class);
        $this->expectExceptionMessage('« bodyfat »');

        $this->importer("date,weight_kg,bodyfat\n2026-08-31,84.3,22\n");
    }

    #[DataProvider('lignesInvalides')]
    public function test_une_ligne_invalide_est_rejetee_avec_son_motif_sans_arreter_les_autres(string $ligne, string $motif): void
    {
        $rapport = $this->importer(self::REPAS.$ligne."\n2026-08-30,dîner,soupe,300,,\n");

        $this->assertBilan([2, 1, 0, 1], $rapport);
        $this->assertStringContainsString($motif, $rapport->rejections()->sole()->reason);
        $this->assertSame('soupe', Meal::sole()->description);
    }

    /**
     * @return array<string, array{string, string}>
     */
    public static function lignesInvalides(): array
    {
        return [
            'date française' => ['31/08/2026,dîner,x,300,,', 'AAAA-MM-JJ'],
            'date impossible' => ['2026-02-30,dîner,x,300,,', 'invalide'],
            'date future' => ['2026-12-21,dîner,x,300,,', 'dans le futur'],
            'moment manquant' => ['2026-08-31,,x,300,,', 'Moment (meal) manquant'],
            'calories manquantes' => ['2026-08-31,dîner,x,,,', 'calories_est'],
            'calories avec unité' => ['2026-08-31,dîner,x,300 kcal,,', 'sans unité'],
            'calories hors bornes' => ['2026-08-31,dîner,x,10001,,', 'entre 0 et 10000'],
            'protéines invalides' => ['2026-08-31,dîner,x,300,beaucoup,', 'protein_g'],
            'virgule sans guillemets' => ['2026-08-31,dîner,x,300,,salade, pain', '7 colonnes au lieu de 6'],
            'description trop longue' => ['2026-08-31,dîner,'.str_repeat('a', 1001).',300,,', 'Texte trop long'],
        ];
    }

    public function test_un_reimport_n_ajoute_que_les_lignes_corrigees(): void
    {
        $this->importer(self::REPAS."2026-08-31,dîner,soupe,300,,\n,dîner,riz,400,,\n");
        $rapport = $this->importer(self::REPAS."2026-08-31,Dîner,soupe,300,,\n2026-09-01,dîner,riz,400,,\n");

        $this->assertBilan([2, 1, 1, 0], $rapport);
        $this->assertSame(2, Meal::count());
    }

    public function test_deux_lignes_identiques_sont_deux_saisies_et_restent_deux_au_reimport(): void
    {
        $csv = self::REPAS."2026-08-31,collation,café,5,,\n2026-08-31,collation,café,5,,\n";

        $this->assertBilan([2, 2, 0, 0], $this->importer($csv));
        $this->assertBilan([2, 0, 2, 0], $this->importer($csv));
    }

    public function test_un_poids_est_arrondi_a_une_decimale_et_l_arrondi_est_compte(): void
    {
        $csv = "date,weight_kg,notes\n2026-08-31,84.25,\n2026-09-01,84,à jeun\n";

        $this->assertSame(1, $this->importer($csv)->rows_rounded);
        $this->assertSame(['84.3', '84.0'], WeighIn::orderBy('measured_on')->pluck('weight_kg')->all());
        $this->assertBilan([2, 0, 2, 0], $this->importer($csv));
    }

    public function test_un_fichier_de_tableur_francais_est_lu(): void
    {
        $csv = "\u{FEFF}date;weight_kg;notes\r\n2026-08-31;84,3;après l'été\r\n\r\n";
        $this->assertBilan([1, 1, 0, 0], $this->importer($csv));

        $windows = mb_convert_encoding("date;weight_kg;notes\r\n2026-09-01;84,1;fête\r\n", 'Windows-1252', 'UTF-8');
        $this->importer($windows);

        $this->assertSame(["après l'été", 'fête'], WeighIn::orderBy('measured_on')->pluck('note')->all());
    }

    public function test_le_numero_de_ligne_tient_compte_des_textes_sur_plusieurs_lignes(): void
    {
        $rapport = $this->importer(self::REPAS."2026-08-31,dîner,\"soupe\npain\",300,,\n,dîner,riz,400,,\n");

        $this->assertSame(4, $rapport->rejections()->sole()->line_no);
        $this->assertSame("soupe\npain", Meal::sole()->description);
    }

    public function test_l_heure_ecrite_dans_le_moment_est_reprise(): void
    {
        $this->importer(self::REPAS."2026-08-31,collation 17h00,x,100,,\n2026-09-01,brunch,x,100,,\n");

        $this->assertSame(['17:00', '12:00'], Meal::orderBy('eaten_at')->get()->map(fn (Meal $repas): string => $repas->eaten_at->format('H:i'))->all());
        $this->assertSame(['collation 17h00', 'brunch'], Meal::orderBy('eaten_at')->pluck('moment')->all());
    }

    public function test_un_export_reimporte_ne_perd_ni_ne_double_rien(): void
    {
        Meal::factory()->for($this->utilisateur)->create(['eaten_at' => '2026-08-31 19:45', 'moment' => 'Dîner', 'description' => "poulet \"rôti\", riz\\\net salade", 'estimated_kcal' => 700, 'protein_g' => 38.5, 'note' => 'chez Léa ; copieux']);
        Meal::factory()->for($this->utilisateur)->create(['eaten_at' => '2026-09-01 11:00', 'moment' => 'Brunch', 'description' => null, 'estimated_kcal' => 500]);
        WeighIn::factory()->for($this->utilisateur)->create(['measured_on' => '2026-08-31', 'weight_kg' => 84.3, 'body_fat_pct' => 28.4, 'note' => null]);
        BodyMeasurement::factory()->for($this->utilisateur)->create(['measured_on' => '2026-08-31', 'value' => 99.5, 'note' => 'mètre ruban, à jeun']);
        BodyMeasurement::factory()->for($this->utilisateur)->masseGrasse()->create(['measured_on' => '2026-08-20', 'value' => 29]);
        $autre = User::factory()->create();

        foreach (TypeHistorique::cases() as $type) {
            $csv = ExportHistorique::csv($this->utilisateur, $type);
            $this->assertStringStartsWith(implode(',', $type->colonnes())."\n", $csv);

            $rapport = $this->importer($csv);
            $this->assertSame([0, 0], [$rapport->rows_imported, $rapport->rows_rejected]);

            $this->actingAs($autre);
            ImportHistorique::importer($autre, $csv, $type->nomFichier());
            $this->assertSame($csv, ExportHistorique::csv($autre, $type));
            $this->actingAs($this->utilisateur);
        }
    }

    /**
     * @param  array{string, string, string}  $attendu  date, valeur, note
     */
    #[DataProvider('mensurations')]
    public function test_un_fichier_de_mensurations_est_importe_puis_exporte(string $csv, TypeHistorique $type, array $attendu, string $motif): void
    {
        $rapport = $this->importer($csv);

        $this->assertSame($type, $rapport->kind);
        $this->assertBilan([3, 1, 0, 2], $rapport);
        $this->assertSame(1, $rapport->rows_rounded);
        $this->assertStringContainsString($motif, $rapport->rejections()->orderBy('line_no')->firstOrFail()->reason);
        $mesure = BodyMeasurement::sole();
        $this->assertSame($type->mesure(), $mesure->kind);
        $this->assertSame($attendu, [$mesure->measured_on->toDateString(), $mesure->value, $mesure->note]);
        $this->assertBilan([3, 0, 1, 2], $this->importer($csv));

        Livewire::test(ImportExport::class)
            ->callAction('exporter'.ucfirst($type->name))
            ->assertFileDownloaded($type->nomFichier(), implode(',', $type->colonnes())."\n".implode(',', $attendu)."\n");
    }

    /**
     * @return array<string, array{string, TypeHistorique, array{string, string, string}, string}>
     */
    public static function mensurations(): array
    {
        return [
            'tour de taille' => ["date,waist_cm,notes\n2026-08-31,98.55,ruban\n2026-09-01,12,\n,98,\n", TypeHistorique::ToursDeTaille, ['2026-08-31', '98.6', 'ruban'], 'tour de taille (waist_cm). Attendu : un nombre entre 40 et 250'],
            'masse grasse' => ["date,bodyfat_pct,notes\n2026-08-31,30.84,balance\n2026-09-01,95,\n,30,\n", TypeHistorique::MassesGrasses, ['2026-08-31', '30.8', 'balance'], 'masse grasse (bodyfat_pct). Attendu : un nombre entre 1 et 80'],
        ];
    }

    public function test_une_masse_grasse_deja_saisie_avec_une_pesee_n_est_pas_importee_en_double(): void
    {
        WeighIn::factory()->for($this->utilisateur)->create(['measured_on' => '2026-09-01', 'body_fat_pct' => 28.4]);
        $csv = "date,bodyfat_pct,notes\n2026-09-01,28.4,balance\n2026-09-01,28.4,seconde mesure\n2026-09-02,28.4,\n";

        $this->assertBilan([3, 2, 1, 0], $this->importer($csv));
        $this->assertBilan([3, 0, 3, 0], $this->importer($csv));
    }

    public function test_un_fichier_qui_melange_deux_types_est_refuse_avec_le_bon_conseil(): void
    {
        $this->expectException(FichierRefuse::class);
        $this->expectExceptionMessage('mélange plusieurs types de données : pesées, tours de taille. Faites un fichier par type');

        $this->importer("date,weight_kg,waist_cm\n2026-08-31,84.3,95\n");
    }

    public function test_la_masse_grasse_saisie_avec_une_pesee_est_exportee(): void
    {
        WeighIn::factory()->for($this->utilisateur)->create(['measured_on' => '2026-09-01', 'body_fat_pct' => 28.4, 'note' => 'note de la pesée']);
        BodyMeasurement::factory()->for($this->utilisateur)->masseGrasse()->create(['measured_on' => '2026-08-20', 'value' => 29]);
        BodyMeasurement::factory()->for(User::factory()->create())->masseGrasse()->create();

        $this->assertSame("date,bodyfat_pct,notes\n2026-08-20,29.0,\n2026-09-01,28.4,\n", ExportHistorique::csv($this->utilisateur, TypeHistorique::MassesGrasses));
    }

    public function test_l_export_se_telecharge_et_ne_contient_que_les_donnees_de_l_utilisateur(): void
    {
        $autre = User::factory()->create();
        WeighIn::factory()->for($autre)->create(['measured_on' => '2026-08-30', 'weight_kg' => 123.4]);

        Livewire::test(ImportExport::class)->callAction('exporterPesees')->assertNotified('Rien à exporter');

        WeighIn::factory()->for($this->utilisateur)->create(['measured_on' => '2026-08-31', 'weight_kg' => 84.3, 'note' => 'à jeun']);

        Livewire::test(ImportExport::class)
            ->callAction('exporterPesees')
            ->assertFileDownloaded('weight.csv', "date,weight_kg,notes\n2026-08-31,84.3,\"à jeun\"\n");
    }

    public function test_le_rapport_et_les_doublons_d_un_autre_utilisateur_sont_ignores(): void
    {
        $autre = User::factory()->create();
        ImportHistorique::importer($autre, "date,weight_kg,notes\n2026-08-31,84.3,\n", 'prive.csv');

        Livewire::test(ImportExport::class)->assertDontSee('prive.csv');
        $this->assertBilan([1, 1, 0, 0], $this->importer("date,weight_kg,notes\n2026-08-31,84.3,\n"));
    }
}
