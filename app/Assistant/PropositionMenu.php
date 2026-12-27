<?php

namespace App\Assistant;

use App\Models\MenuItem;
use App\Models\User;
use App\Models\WeeklyMenu;
use App\Services\Nombre;
use Illuminate\Support\Facades\DB;
use Laraskel\Llm\Assistant;
use Laraskel\Llm\EchecLlm;
use Prism\Prism\Schema\ArraySchema;
use Prism\Prism\Schema\BooleanSchema;
use Prism\Prism\Schema\NumberSchema;
use Prism\Prism\Schema\ObjectSchema;
use Prism\Prism\Schema\StringSchema;

/**
 * Cas d'usage « proposer un menu de semaine » (FR-54) : à partir du profil,
 * de l'objectif, des aliments fréquents et des habitudes de l'utilisateur, et de
 * la saison, l'assistant propose les repas de la semaine, que l'utilisateur édite ensuite.
 * La proposition remplace les repas déjà prévus dans le menu ; Miam contrôle
 * lui-même le budget de chaque jour et le repas libre, et signale les écarts.
 */
final class PropositionMenu
{
    public const CAS_USAGE = 'proposition-menu';

    /**
     * Plafond de jetons de la réponse : 7 jours de 3 à 4 repas en JSON
     * dépassent le plafond par défaut de la brique (essai réel : 4 000 jetons
     * atteints), et une réponse tronquée est refusée. Seuls les jetons
     * produits sont facturés. À accorder avec LARASKEL_LLM_DELAI : comptez
     * environ 150 jetons par seconde (essai réel), soit près de 110 s au plafond.
     */
    public const JETONS_MAX = 16000;

    /**
     * Écart admis entre les calories d'un jour et le budget quotidien (± 10 %).
     */
    public const TOLERANCE_BUDGET = 0.10;

    public function __construct(private readonly Assistant $assistant) {}

    /**
     * @throws EchecLlm assistant indisponible ou réponse inexploitable (le menu est alors inchangé)
     */
    public function proposer(User $utilisateur, WeeklyMenu $menu, bool $avecRepasLibre, ?string $consignes): MenuPropose
    {
        ModeleBranche::verifier($this->assistant);

        $reponse = $this->assistant->pour(self::CAS_USAGE)
            ->systeme('dieteticien', ['contexte' => AssistantContext::depuisConfiguration()->pourMenu($utilisateur)])
            ->gabarit('proposition-menu', [
                'semaine' => $menu->libelle(),
                'saison' => self::saison((int) $menu->week_start->month),
                'avecRepasLibre' => $avecRepasLibre,
                'tolerancePct' => (int) (self::TOLERANCE_BUDGET * 100),
                'consignes' => filled($consignes) ? trim((string) $consignes) : null,
            ])
            ->structure(self::schema())
            ->jetonsMax(self::JETONS_MAX)
            ->executer();

        $repas = self::depuisDonnees($reponse->donnees ?? [], $avecRepasLibre);

        DB::transaction(function () use ($menu, $repas): void {
            $menu->items()->delete();
            $menu->items()->createMany($repas);
        });

        $objectif = $utilisateur->goals()
            ->withoutGlobalScope('utilisateur_courant')
            ->latest('effective_from')
            ->latest('id')
            ->first();

        return new MenuPropose(self::avertissements($repas, $objectif?->daily_calorie_budget, $avecRepasLibre, $objectif?->calorie_target_kcal), $reponse->mentionTransparence());
    }

    /**
     * Écarts entre la proposition et la demande : jours hors du budget à
     * {@see self::TOLERANCE_BUDGET} près, repas libre demandé mais absent. Le
     * jour du repas libre, non quantifié, n'est pas comparé au budget. Le menu
     * est gardé malgré eux : l'utilisateur le corrige plus vite qu'il n'attend
     * une nouvelle proposition. Avec des calories visées (FR-67), un jour
     * convient entre elles, à la tolérance près, et le budget.
     *
     * @param  list<array{day: int, moment: string, description: string, indicative_kcal: ?int, is_free_meal: bool}>  $repas
     * @return list<string>
     */
    public static function avertissements(array $repas, ?int $budget, bool $avecRepasLibre, ?int $visees = null): array
    {
        $avertissements = [];
        $joursLibres = array_column(array_filter($repas, fn (array $unRepas): bool => $unRepas['is_free_meal']), 'day');

        if ($avecRepasLibre && $joursLibres === []) {
            $avertissements[] = 'Le repas libre demandé n\'a pas été prévu : cochez « Repas libre » sur le repas de votre choix.';
        }

        if ($budget === null) {
            return $avertissements;
        }

        $reference = $visees ?? $budget;
        $minimum = $reference * (1 - self::TOLERANCE_BUDGET);
        $maximum = $visees === null ? $budget * (1 + self::TOLERANCE_BUDGET) : $budget;
        $horsBudget = [];

        foreach (array_diff_key(MenuItem::JOURS, array_flip($joursLibres)) as $jour => $nom) {
            $total = array_sum(array_column(array_filter($repas, fn (array $unRepas): bool => $unRepas['day'] === $jour), 'indicative_kcal'));

            if ($total < $minimum || $total > $maximum) {
                $horsBudget[] = mb_strtolower($nom).' ('.Nombre::entier($total).' kcal)';
            }
        }

        if ($horsBudget !== []) {
            $avertissements[] = $visees !== null ? sprintf(
                'Jours loin de vos %s kcal visées ou au-dessus de votre budget de %s kcal : %s. Ajustez les quantités de ces jours.',
                Nombre::entier($visees),
                Nombre::entier($budget),
                implode(', ', $horsBudget),
            ) : sprintf(
                'Jours à plus de %d %% de votre budget de %s kcal : %s. Ajustez les quantités de ces jours.',
                self::TOLERANCE_BUDGET * 100,
                Nombre::entier($budget),
                implode(', ', $horsBudget),
            );
        }

        return $avertissements;
    }

    /**
     * Format de réponse demandé au modèle.
     */
    public static function schema(): ObjectSchema
    {
        return new ObjectSchema(
            name: 'menu_semaine',
            description: 'Menu indicatif d\'une semaine',
            properties: [
                new ArraySchema('repas', 'Repas de la semaine', new ObjectSchema(
                    name: 'repas',
                    description: 'Un repas du menu',
                    properties: [
                        new NumberSchema('jour', 'Jour de la semaine : 1 = lundi … 7 = dimanche'),
                        new StringSchema('moment', 'Petit-déjeuner, Déjeuner, Collation, Dîner…'),
                        new StringSchema('description', 'Plats et quantités indicatives, en une seule ligne courte'),
                        new NumberSchema('kcal', 'Kilocalories indicatives du repas ; 0 pour le repas libre'),
                        new BooleanSchema('libre', 'Vrai pour le repas libre de la semaine, non quantifié'),
                    ],
                    requiredFields: ['jour', 'moment', 'description', 'kcal', 'libre'],
                )),
            ],
            requiredFields: ['repas'],
        );
    }

    /**
     * Traduit la réponse en repas du menu. Un repas sans jour valide (1 à 7) ou
     * sans description est ignoré ; seul le premier repas libre le reste, sans
     * calories ; les suivants, ou tous si aucun n'est demandé, redeviennent des
     * repas ordinaires, sans calories s'il n'en annonce pas. Une proposition
     * qui laisse un jour sans repas est refusée : elle remplacerait un menu
     * complet par un menu à trous.
     *
     * @param  array<string, mixed>  $donnees
     * @return list<array{day: int, moment: string, description: string, indicative_kcal: ?int, is_free_meal: bool}>
     *
     * @throws EchecLlm aucun repas exploitable, ou jours sans repas
     */
    public static function depuisDonnees(array $donnees, bool $avecRepasLibre = true): array
    {
        $repas = [];
        $libreDejaPrevu = false;

        foreach (is_array($donnees['repas'] ?? null) ? $donnees['repas'] : [] as $ligne) {
            if (! is_array($ligne) || ! is_numeric($ligne['jour'] ?? null) || ! is_string($ligne['description'] ?? null)) {
                continue;
            }

            $jour = (int) $ligne['jour'];
            $description = mb_substr(trim($ligne['description']), 0, 1000);

            if (! array_key_exists($jour, MenuItem::JOURS) || $description === '') {
                continue;
            }

            $moment = is_string($ligne['moment'] ?? null) && trim($ligne['moment']) !== '' ? mb_substr(trim($ligne['moment']), 0, 40) : 'Repas';
            $annonceLibre = ($ligne['libre'] ?? false) === true;
            $libre = $annonceLibre && $avecRepasLibre && ! $libreDejaPrevu;
            $libreDejaPrevu = $libreDejaPrevu || $libre;
            $kcal = is_numeric($ligne['kcal'] ?? null) ? min(65535, max(0, (int) round((float) $ligne['kcal']))) : null;

            $repas[] = [
                'day' => $jour,
                'moment' => $moment,
                'description' => $description,
                'indicative_kcal' => $libre || ($annonceLibre && $kcal === 0) ? null : $kcal,
                'is_free_meal' => $libre,
            ];
        }

        if ($repas === []) {
            throw new EchecLlm('L\'assistant n\'a proposé aucun repas exploitable : relancez la proposition ou composez le menu vous-même.');
        }

        $joursManquants = array_diff_key(MenuItem::JOURS, array_flip(array_column($repas, 'day')));

        if ($joursManquants !== []) {
            throw new EchecLlm('L\'assistant a proposé un menu incomplet (aucun repas exploitable pour : '.mb_strtolower(implode(', ', $joursManquants)).') ; votre menu n\'a pas été modifié. Relancez la proposition.');
        }

        return $repas;
    }

    /**
     * Saison (hémisphère nord) d'un mois, pour orienter vers les produits de saison.
     */
    public static function saison(int $mois): string
    {
        return match (true) {
            $mois >= 3 && $mois <= 5 => 'printemps',
            $mois >= 6 && $mois <= 8 => 'été',
            $mois >= 9 && $mois <= 11 => 'automne',
            default => 'hiver',
        };
    }
}
