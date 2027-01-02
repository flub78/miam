<?php

namespace App\Services;

/**
 * Numéro d'un produit du commerce (GTIN) lu sur son emballage (FR-87) : code-barres de
 * 8, 12 ou 13 chiffres, ou QR code qui contient ce numéro.
 */
final class CodeProduit
{
    /**
     * Numéro sur 8 ou 13 chiffres (14 pour un lot), `null` si le texte n'en contient
     * pas. Le chiffre de contrôle écarte une faute de frappe ou une mauvaise lecture.
     */
    public static function lire(string $texte): ?string
    {
        $texte = trim($texte);

        // QR code au format GS1 : https://id.gs1.org/01/03017620422003/…
        if (preg_match('~^https?://[^\s?#]+?/01/(\d{8,14})(?:[/?#]|$)~i', $texte, $trouve) === 1) {
            $texte = $trouve[1];
        }

        $chiffres = (string) preg_replace('/[\s-]+/', '', $texte);

        if (preg_match('/^(?:\d{8}|\d{12,14})$/', $chiffres) !== 1 || ! self::controle($chiffres)) {
            return null;
        }

        // le même produit s'écrit sur 12, 13 ou 14 chiffres, complété par des zéros
        $court = ltrim($chiffres, '0');

        return match (true) {
            strlen($chiffres) === 8 => $chiffres,
            $court === '' => null,
            strlen($chiffres) === 14 && strlen($court) <= 8 => str_pad($court, 8, '0', STR_PAD_LEFT),
            default => str_pad($court, 13, '0', STR_PAD_LEFT),
        };
    }

    private static function controle(string $chiffres): bool
    {
        $somme = 0;

        foreach (array_reverse(array_map(intval(...), str_split($chiffres))) as $rang => $chiffre) {
            $somme += $rang % 2 === 0 ? $chiffre : 3 * $chiffre;
        }

        return $somme % 10 === 0;
    }
}
