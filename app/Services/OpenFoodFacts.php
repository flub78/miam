<?php

namespace App\Services;

use App\Enums\Nutriment;
use App\Exceptions\ServiceIndisponible;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

/**
 * Produits du commerce décrits par Open Food Facts (FR-87), base libre remplie par des
 * bénévoles : ses valeurs sont à vérifier par l'utilisateur. Seul le numéro du produit
 * est envoyé, jamais rien de l'utilisateur.
 */
final class OpenFoodFacts
{
    public const MENTION = 'Open Food Facts (licence ODbL)';

    private const KJ_PAR_KCAL = 4.184;

    private const CHAMPS = [
        Nutriment::Proteines->value => 'proteins_100g',
        Nutriment::Glucides->value => 'carbohydrates_100g',
        Nutriment::Lipides->value => 'fat_100g',
        Nutriment::Fibres->value => 'fiber_100g',
    ];

    /**
     * Valeurs du produit pour le formulaire de la table de référence, `null` s'il est
     * inconnu. Une valeur absente ou impossible est laissée vide.
     *
     * @return ?array<string, string|float|null>
     *
     * @throws ServiceIndisponible
     */
    public static function chercher(string $code): ?array
    {
        try {
            $reponse = Http::baseUrl((string) config('miam.produits.adresse'))
                ->withUserAgent((string) config('miam.produits.agent'))
                ->acceptJson()
                ->connectTimeout(3)
                ->timeout((int) config('miam.produits.delai_secondes'))
                ->get('/api/v2/product/'.$code.'.json', ['fields' => 'product_name,product_name_fr,brands,nutriments']);
        } catch (ConnectionException) {
            throw new ServiceIndisponible('Open Food Facts ne répond pas.');
        }

        if ($reponse->status() !== 404 && ! $reponse->successful()) {
            throw new ServiceIndisponible(sprintf('Open Food Facts a renvoyé une erreur (%d).', $reponse->status()));
        }

        $produit = $reponse->json('product');

        if ($reponse->status() === 404 || ! is_array($produit) || (int) $reponse->json('status') !== 1) {
            return null;
        }

        $valeurs = is_array($produit['nutriments'] ?? null) ? $produit['nutriments'] : [];
        $kcal = self::nombre($valeurs['energy-kcal_100g'] ?? null, ReferenceFoodLearning::MAXIMUM_POUR_100)
            ?? self::nombre(is_numeric($valeurs['energy_100g'] ?? null) ? $valeurs['energy_100g'] / self::KJ_PAR_KCAL : null, ReferenceFoodLearning::MAXIMUM_POUR_100);
        $resultat = ['label' => self::nom($produit), 'kcal_per_100' => $kcal];

        foreach (Nutriment::cases() as $nutriment) {
            $resultat[$nutriment->pour100()] = self::nombre($valeurs[self::CHAMPS[$nutriment->value]] ?? null, ReferenceFoodLearning::PROTEINES_MAXIMUM_POUR_100);
        }

        return $resultat;
    }

    /**
     * Nom suivi de la marque, sauf si le nom la contient déjà.
     *
     * @param  array<string, mixed>  $produit
     */
    private static function nom(array $produit): ?string
    {
        $texte = fn (string $champ): string => is_string($produit[$champ] ?? null) ? Str::squish($produit[$champ]) : '';
        $nom = $texte('product_name_fr') ?: $texte('product_name');
        $marque = trim(Str::before($texte('brands'), ','));

        if ($nom !== '' && $marque !== '' && ! Str::contains(Str::ascii($nom), Str::ascii($marque), ignoreCase: true)) {
            $nom .= " ({$marque})";
        }

        return $nom === '' ? null : Str::limit($nom, 147);
    }

    private static function nombre(mixed $valeur, int $maximum): ?float
    {
        return is_numeric($valeur) && $valeur >= 0 && $valeur <= $maximum ? round((float) $valeur, 1) : null;
    }
}
