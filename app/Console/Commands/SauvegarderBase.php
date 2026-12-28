<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Contracts\Process\ProcessResult;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Process;
use Laraskel\Dev\Deploiement\ConfigurationHestia;
use Laraskel\Dev\Deploiement\Execution;
use Laraskel\Dev\Deploiement\ServeurHestia;
use PDO;
use RuntimeException;
use Throwable;

/**
 * Copie la base de production dans le dossier `sauvegardes` du projet (ou celle du
 * poste, avec `--locale`), chiffrée si la variable d'environnement MIAM_PASSWORD est définie. Seule une copie chiffrée
 * peut être versionnée : `.gitignore` écarte les `*.sqlite`, pas les `*.sqlite.enc`.
 *
 * Le chiffrement passe par la commande `openssl`, pour qu'une sauvegarde se
 * déchiffre sans Miam. La base de production vient par SSH, avec les réglages de
 * `laraskel:deployer` : la commande se lance donc depuis le poste de développement.
 */
class SauvegarderBase extends Command
{
    public const VARIABLE = 'MIAM_PASSWORD';

    /**
     * Paramètres communs au chiffrement et au déchiffrement. Les changer rend
     * illisibles, avec la commande affichée, les sauvegardes déjà faites.
     */
    private const CHIFFREMENT = ['-aes-256-cbc', '-pbkdf2', '-iter', '1000000', '-md', 'sha256', '-pass', 'env:'.self::VARIABLE];

    /**
     * En dessous, un avertissement : un fichier publié s'attaque sans limite d'essais.
     */
    private const LONGUEUR_CONSEILLEE = 16;

    /**
     * Copie cohérente faite par SQLite sur le serveur, sans arrêter le site.
     */
    private const COPIE_DISTANTE = '$b = new PDO("sqlite:".$argv[1]); $b->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION); $b->exec("VACUUM INTO ".$b->quote($argv[2]));';

    protected $signature = 'miam:sauvegarder-base
                            {--locale : Sauvegarder la base de ce poste au lieu de celle de production}
                            {--config= : Réglages du serveur ; par défaut, deploy.hestia.env dans le projet}
                            {--dossier= : Dossier de destination ; par défaut, « sauvegardes » dans le projet}';

    protected $description = 'Sauvegarde la base de production dans le projet, chiffrée si MIAM_PASSWORD est définie';

    public function handle(): int
    {
        $dossier = rtrim((string) ($this->option('dossier') ?? base_path('sauvegardes')), '/');
        $origine = $this->option('locale') ? 'poste' : 'production';
        $copie = $dossier."/miam-{$origine}-".now()->format('Y-m-d-His').'.sqlite';
        $motDePasse = (string) getenv(self::VARIABLE);
        $masque = umask(0077); // fichiers créés, même temporaires, illisibles pour les autres comptes

        try {
            $this->preparer($copie);
            $this->option('locale') ? $this->copier($copie) : $this->rapatrier($copie);

            if ($motDePasse !== '') {
                $this->chiffrer($copie, $motDePasse);
            }
        } catch (Throwable $erreur) {
            $this->error('Sauvegarde impossible : '.$erreur->getMessage());

            return self::FAILURE;
        } finally {
            umask($masque);
        }

        if ($motDePasse === '') {
            $this->info("Base ({$origine}) sauvegardée EN CLAIR : {$copie}");
            $this->warn('Ne versionnez pas ce fichier (git l\'ignore). Pour une copie chiffrée, définissez la variable '.self::VARIABLE.' puis relancez.');

            return self::SUCCESS;
        }

        $this->info("Base ({$origine}) sauvegardée et chiffrée : {$copie}.enc");

        if (mb_strlen($motDePasse) < self::LONGUEUR_CONSEILLEE) {
            $this->warn(sprintf('Mot de passe court : prenez au moins %d caractères avant de publier ce fichier, qui pourra être attaqué sans limite d\'essais.', self::LONGUEUR_CONSEILLEE));
        }

        $this->line('Pour la versionner : git add '.escapeshellarg($copie.'.enc'));
        $this->line('Pour la déchiffrer : '.implode(' ', ['openssl', 'enc', '-d', ...self::CHIFFREMENT, '-in', escapeshellarg($copie.'.enc'), '-out', 'restauree.sqlite']));

        return self::SUCCESS;
    }

    private function preparer(string $copie): void
    {
        if (File::exists($copie) || File::exists($copie.'.enc')) {
            throw new RuntimeException("le fichier {$copie} existe déjà. Relancez dans une seconde.");
        }

        File::ensureDirectoryExists(dirname($copie), 0700);
    }

    /**
     * Copie la base de production par SSH. Le serveur n'est pas modifié : sa copie
     * temporaire est effacée, même en cas d'échec.
     */
    private function rapatrier(string $copie): void
    {
        $fichier = (string) ($this->option('config') ?? base_path('deploy.hestia.env'));

        if (! File::isFile($fichier)) {
            throw new RuntimeException("{$fichier} est introuvable, or il indique le serveur de production. Lancez la commande depuis le poste qui déploie, ou ajoutez --locale pour sauvegarder la base de ce poste.");
        }

        $configuration = ConfigurationHestia::depuisFichier($fichier);
        $this->line("Copie de la base de {$configuration->domaine}…");
        $base = escapeshellarg($configuration->base());
        $script = "umask 077; test -f {$base} || { echo 'Base introuvable sur le serveur.' >&2; exit 1; }"
            .'; d=$(mktemp -d) || exit 1; trap \'rm -rf "$d"\' EXIT; '
            .$configuration->binairePhp().' -r '.escapeshellarg(self::COPIE_DISTANTE)." {$base} \"\$d/base.sqlite\" >&2 && cat \"\$d/base.sqlite\"";
        $contenu = Execution::exiger((new ServeurHestia($configuration))->utilisateur($script), 'La copie de la base de production')->output();

        try {
            if (File::put($copie, $contenu) !== strlen($contenu)) {
                throw new RuntimeException("impossible d'écrire {$copie} en entier. Vérifiez l'espace disque.");
            }

            if (! str_starts_with($contenu, "SQLite format 3\0") || (new PDO('sqlite:'.$copie))->query('pragma integrity_check')->fetchColumn() !== 'ok') {
                throw new RuntimeException('la base reçue du serveur est incomplète ou abîmée. Relancez la commande.');
            }
        } catch (Throwable $erreur) {
            File::delete($copie);

            throw $erreur;
        }
    }

    /**
     * Copie faite par SQLite : cohérente même si l'application est en service.
     */
    private function copier(string $copie): void
    {
        $connexion = DB::connection();

        if ($connexion->getDriverName() !== 'sqlite') {
            throw new RuntimeException("la connexion « {$connexion->getName()} » n'est pas une base SQLite, seul type pris en charge. Vérifiez DB_CONNECTION dans .env.");
        }

        try {
            $connexion->statement('VACUUM INTO ?', [$copie]);
        } catch (Throwable $erreur) {
            File::delete($copie);

            throw $erreur;
        }
    }

    /**
     * Remplace la copie en clair par sa version chiffrée, après avoir vérifié
     * qu'elle se déchiffre à l'identique. En cas d'échec, il ne reste rien.
     */
    private function chiffrer(string $copie, string $motDePasse): void
    {
        $chiffree = $copie.'.enc';
        $relue = $copie.'.relue.sqlite';

        try {
            $this->exiger($this->openssl($motDePasse, ['-salt', '-in', $copie, '-out', $chiffree]), 'le chiffrement a échoué');
            $this->exiger($this->openssl($motDePasse, ['-d', '-in', $chiffree, '-out', $relue]), 'la relecture du fichier chiffré a échoué');

            if (hash_file('sha256', $copie) !== hash_file('sha256', $relue)) {
                throw new RuntimeException('le fichier chiffré ne redonne pas la base d\'origine.');
            }
        } catch (Throwable $erreur) {
            File::delete($chiffree);

            throw $erreur;
        } finally {
            File::delete([$copie, $relue]);
        }
    }

    /**
     * Le mot de passe passe par l'environnement : une option serait visible dans
     * la liste des processus.
     *
     * @param  list<string>  $arguments
     */
    private function openssl(string $motDePasse, array $arguments): ProcessResult
    {
        return Process::env([self::VARIABLE => $motDePasse])->run(['openssl', 'enc', ...self::CHIFFREMENT, ...$arguments]);
    }

    private function exiger(ProcessResult $resultat, string $echec): void
    {
        if ($resultat->failed()) {
            throw new RuntimeException($echec.'. Vérifiez que la commande openssl (1.1.1 ou plus) est installée. '.trim($resultat->errorOutput()));
        }
    }
}
