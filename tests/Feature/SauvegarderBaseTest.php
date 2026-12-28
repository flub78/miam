<?php

namespace Tests\Feature;

use Illuminate\Process\PendingProcess;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Process;
use PDO;
use Tests\TestCase;

/**
 * Sauvegarde de la base dans le projet : en clair ou chiffrée, et ce que git en accepte.
 */
class SauvegarderBaseTest extends TestCase
{
    private const MOT_DE_PASSE = 'un mot de passe assez long';

    private string $dossier;

    private string $connexionInitiale;

    private string|false $motDePasseInitial;

    protected function setUp(): void
    {
        parent::setUp();
        $this->dossier = sys_get_temp_dir().'/miam-sauvegarde-'.uniqid();
        File::ensureDirectoryExists($this->dossier);
        $this->motDePasseInitial = getenv('MIAM_PASSWORD');
        putenv('MIAM_PASSWORD');

        // une base sur disque : celle des tests, en mémoire et en transaction, ne se copie pas
        $this->connexionInitiale = DB::getDefaultConnection();
        touch($this->dossier.'/source.sqlite');
        config(['database.connections.a_sauvegarder' => ['driver' => 'sqlite', 'database' => $this->dossier.'/source.sqlite', 'prefix' => '']]);
        DB::setDefaultConnection('a_sauvegarder');
        DB::statement('create table notes (texte text)');
        DB::table('notes')->insert(['texte' => 'donnée personnelle']);
    }

    protected function tearDown(): void
    {
        DB::purge('a_sauvegarder');
        DB::setDefaultConnection($this->connexionInitiale);
        putenv($this->motDePasseInitial === false ? 'MIAM_PASSWORD' : 'MIAM_PASSWORD='.$this->motDePasseInitial);
        File::deleteDirectory($this->dossier);
        parent::tearDown();
    }

    /**
     * @return list<string>
     */
    private function sauvegardes(): array
    {
        return File::isDirectory($this->dossier.'/copies') ? array_map(strval(...), File::glob($this->dossier.'/copies/*')) : [];
    }

    private function note(string $base): mixed
    {
        return (new PDO('sqlite:'.$base))->query('select texte from notes')?->fetchColumn();
    }

    public function test_sans_mot_de_passe_la_copie_est_en_clair_et_signalee(): void
    {
        $this->artisan('miam:sauvegarder-base', ['--locale' => true, '--dossier' => $this->dossier.'/copies'])
            ->expectsOutputToContain('EN CLAIR')
            ->expectsOutputToContain('MIAM_PASSWORD')
            ->assertSuccessful();

        $copie = $this->sauvegardes()[0];
        $this->assertStringEndsWith('.sqlite', $copie);
        $this->assertSame('donnée personnelle', $this->note($copie));
        $this->assertSame(0600, fileperms($copie) & 0777);
    }

    public function test_avec_mot_de_passe_seule_la_copie_chiffree_reste_et_elle_se_dechiffre(): void
    {
        putenv('MIAM_PASSWORD='.self::MOT_DE_PASSE);

        $this->artisan('miam:sauvegarder-base', ['--locale' => true, '--dossier' => $this->dossier.'/copies'])
            ->expectsOutputToContain('chiffrée')
            ->doesntExpectOutputToContain(self::MOT_DE_PASSE)
            ->assertSuccessful();

        $this->assertCount(1, $this->sauvegardes());
        $chiffree = $this->sauvegardes()[0];
        $this->assertStringEndsWith('.sqlite.enc', $chiffree);
        $this->assertStringNotContainsString('SQLite format', (string) file_get_contents($chiffree));

        // la commande documentée dans le README
        $dechiffrer = fn (string $motDePasse): bool => Process::env(['MIAM_PASSWORD' => $motDePasse])->run([
            'openssl', 'enc', '-d', '-aes-256-cbc', '-pbkdf2', '-iter', '1000000', '-md', 'sha256', '-pass', 'env:MIAM_PASSWORD',
            '-in', $chiffree, '-out', $this->dossier.'/restauree.sqlite',
        ])->successful();
        $this->assertTrue($dechiffrer(self::MOT_DE_PASSE));
        $this->assertSame('donnée personnelle', $this->note($this->dossier.'/restauree.sqlite'));
    }

    public function test_un_mot_de_passe_court_est_signale(): void
    {
        putenv('MIAM_PASSWORD=court');

        $this->artisan('miam:sauvegarder-base', ['--locale' => true, '--dossier' => $this->dossier.'/copies'])
            ->expectsOutputToContain('Mot de passe court')
            ->assertSuccessful();
    }

    public function test_un_chiffrement_en_echec_ne_laisse_aucune_copie(): void
    {
        putenv('MIAM_PASSWORD='.self::MOT_DE_PASSE);
        Process::fake(['*' => Process::result(errorOutput: 'openssl absent', exitCode: 127)]);

        $this->artisan('miam:sauvegarder-base', ['--locale' => true, '--dossier' => $this->dossier.'/copies'])
            ->expectsOutputToContain('le chiffrement a échoué')
            ->assertFailed();

        $this->assertSame([], $this->sauvegardes());
    }

    public function test_une_base_autre_que_sqlite_est_refusee(): void
    {
        config(['database.connections.autre' => ['driver' => 'mysql', 'host' => 'absent.invalid', 'database' => 'x', 'username' => 'x', 'password' => 'x']]);
        DB::setDefaultConnection('autre');

        $this->artisan('miam:sauvegarder-base', ['--locale' => true, '--dossier' => $this->dossier.'/copies'])
            ->expectsOutputToContain('n\'est pas une base SQLite')
            ->assertFailed();
    }

    /**
     * @return array<string, mixed>
     */
    private function optionsProduction(): array
    {
        file_put_contents($this->dossier.'/deploy.env', "DEPLOY_SSH=serveur-test\nDEPLOY_HESTIA_USER=alice\nDEPLOY_DOMAINE=miam.exemple.test\nDEPLOY_PHP=8.4\nDEPLOY_APP=miam\n");

        return ['--config' => $this->dossier.'/deploy.env', '--dossier' => $this->dossier.'/copies'];
    }

    public function test_par_defaut_la_base_de_production_est_rapatriee_par_ssh(): void
    {
        Process::fake(['*' => Process::result((string) file_get_contents($this->dossier.'/source.sqlite'))]);

        $this->artisan('miam:sauvegarder-base', $this->optionsProduction())
            ->expectsOutputToContain('miam.exemple.test')
            ->assertSuccessful();

        $this->assertStringContainsString('/miam-production-', $this->sauvegardes()[0]);
        $this->assertSame('donnée personnelle', $this->note($this->sauvegardes()[0]));
        Process::assertRan(fn (PendingProcess $processus): bool => is_array($processus->command)
            && $processus->command[0] === 'ssh' && in_array('serveur-test', $processus->command, true)
            && str_contains((string) end($processus->command), '/home/alice/web/miam.exemple.test/private/miam/database.sqlite'));
    }

    public function test_une_base_de_production_injoignable_ou_abimee_ne_laisse_aucune_copie(): void
    {
        $entiere = (string) file_get_contents($this->dossier.'/source.sqlite');
        Process::fake(['*' => Process::sequence()
            ->push(Process::result(errorOutput: 'Connection refused', exitCode: 255))
            ->push(Process::result(substr($entiere, 0, 4096)))
            ->push(Process::result('Bienvenue'))]);

        foreach (['Connection refused', 'Sauvegarde impossible', 'incomplète ou abîmée'] as $message) {
            $this->artisan('miam:sauvegarder-base', $this->optionsProduction())->expectsOutputToContain($message)->assertFailed();
            $this->assertSame([], $this->sauvegardes());
        }
    }

    public function test_sans_reglages_du_serveur_la_commande_dit_quoi_faire(): void
    {
        $this->artisan('miam:sauvegarder-base', ['--config' => $this->dossier.'/absent.env', '--dossier' => $this->dossier.'/copies'])
            ->expectsOutputToContain('--locale')
            ->assertFailed();
    }

    public function test_git_ignore_une_copie_en_clair_et_accepte_une_copie_chiffree(): void
    {
        $ignore = fn (string $fichier): ?int => Process::path(base_path())->run(['git', 'check-ignore', '--quiet', '--no-index', $fichier])->exitCode();

        $this->assertSame(0, $ignore('sauvegardes/miam-production-2026-12-28-100000.sqlite'));
        $this->assertSame(0, $ignore('restauree.sqlite'));
        $this->assertSame(1, $ignore('sauvegardes/miam-production-2026-12-28-100000.sqlite.enc'));
    }
}
