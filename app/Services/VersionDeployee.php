<?php

namespace App\Services;

use Carbon\CarbonImmutable;

/**
 * Version en service, d'après le fichier que `laraskel:deployer` ajoute à
 * l'application (« application 9ccc76b3ad, laraskel 5859d86c52 »). L'envoi au
 * serveur conserve la date du fichier : c'est celle du déploiement.
 */
final readonly class VersionDeployee
{
    public const FICHIER = '.version-deployee';

    private function __construct(
        public string $commit,
        public CarbonImmutable $date,
    ) {}

    /**
     * `null` hors d'un déploiement (poste de développement) ou si le fichier ne
     * nomme pas le commit de l'application.
     */
    public static function lire(?string $chemin = null): ?self
    {
        $chemin ??= base_path(self::FICHIER);

        if (! is_file($chemin) || ! is_readable($chemin) || preg_match('/\bapplication ([0-9a-f]{7,40})\b/', (string) file_get_contents($chemin), $trouve) !== 1) {
            return null;
        }

        return new self($trouve[1], CarbonImmutable::createFromTimestamp((int) filemtime($chemin), config('app.timezone')));
    }
}
