<?php

namespace App\Assistant;

use App\Enums\Nutriment;
use App\Enums\TypeMesure;
use App\Filament\App\Widgets\Tendance;
use App\Models\AcquiredHabitChange;
use App\Models\Goal;
use App\Models\HabitAnalysis;
use App\Models\JournalEntry;
use App\Models\Meal;
use App\Models\MealItem;
use App\Models\ReferenceFood;
use App\Models\SuspensionPeriod;
use App\Models\User;
use App\Models\WeighIn;
use App\Services\ContextImpact;
use App\Services\DailyBalance;
use App\Services\Mensurations;
use App\Services\NutrientEstimator;
use App\Services\NutrientIntake;
use App\Services\WeightTrend;
use Carbon\CarbonImmutable;
use Illuminate\Support\Str;

/**
 * Données de l'utilisateur transmises à l'assistant (FR-45), réduites à ce que
 * chaque demande exige : {@see self::pourCoaching()}, {@see self::pourMenu()},
 * {@see self::pourObjectifs()}
 * et {@see self::alimentsConnus()} pour l'estimation d'un repas.
 *
 * Ce que Miam sait calculer (tendance du poids, budget restant, totaux par
 * jour, impact des contextes) est transmis calculé, pas à déduire de données
 * brutes. Les valeurs absentes et les rubriques vides sont omises, et les
 * volumes bornés (`config/miam.php`, `assistant`, et constantes ci-dessous).
 * Les lectures ciblent explicitement l'utilisateur passé, sans dépendre de
 * l'utilisateur connecté.
 */
final readonly class AssistantContext
{
    /**
     * Période des synthèses (poids, contextes, suspensions), en semaines.
     */
    public const SEMAINES = 8;

    /**
     * Jours dont le total de calories est détaillé.
     */
    public const JOURS_CALORIES = 14;

    /**
     * Période sur laquelle l'évolution d'une mensuration est calculée, en jours.
     */
    public const JOURS_MENSURATIONS = 90;

    public const AUTRES_OBJECTIFS = 3;

    public const HABITUDES_ACQUISES = 20;

    /**
     * Dernières entrées du journal de suivi, chacune tronquée à
     * {@see self::LONGUEUR_ENTREE} caractères.
     */
    public const ENTREES_JOURNAL = 5;

    public const LONGUEUR_ENTREE = 600;

    public const LONGUEUR_ANALYSE = 6000;

    /**
     * Aliments les plus fréquents transmis pour composer un menu, et période
     * sur laquelle ils sont comptés, en jours.
     */
    public const ALIMENTS_FREQUENTS = 25;

    public const JOURS_ALIMENTS_FREQUENTS = 90;

    /**
     * Aliments connus transmis au plus quand une description permet de les choisir.
     */
    public const ALIMENTS_PROCHES = 40;

    /**
     * Mots d'une description qui ne désignent pas un aliment, sans pluriel.
     */
    private const MOTS_IGNORES = ['avec', 'san', 'une', 'des', 'les', 'aux', 'sur', 'pour', 'dan', 'par', 'environ', 'piece', 'portion', 'tranche', 'assiette', 'petit', 'petite', 'grand', 'grande', 'gro', 'grosse', 'bol', 'verre', 'cuit', 'cuite', 'cru', 'crue'];

    public function __construct(
        public int $pesees,
        public int $repas,
        public int $aliments,
    ) {}

    public static function depuisConfiguration(): self
    {
        return new self(
            pesees: max(0, (int) config('miam.assistant.pesees', 7)),
            repas: max(0, (int) config('miam.assistant.repas', 12)),
            aliments: max(0, (int) config('miam.assistant.aliments', 400)),
        );
    }

    /**
     * Contexte du dialogue de coaching : profil, objectifs, synthèses calculées
     * du poids et des calories, derniers repas, habitudes.
     *
     * @return array<string, mixed>
     */
    public function pourCoaching(User $utilisateur): array
    {
        $objectifs = $this->objectifs($utilisateur);

        return self::sansVides([
            'maintenant' => CarbonImmutable::now()->format('Y-m-d H:i'),
            'profil' => $this->profil($utilisateur, avecDepart: true),
            'objectif_en_vigueur' => $objectifs[0] ?? null,
            'autres_objectifs' => array_slice($objectifs, 1, self::AUTRES_OBJECTIFS),
            'poids' => $this->poids($utilisateur),
            'mensurations' => $this->mensurations($utilisateur),
            'calories' => $this->calories($utilisateur),
            'proteines' => $this->proteines($utilisateur),
            'autres_nutriments' => $this->autresNutriments($utilisateur),
            'impact_des_contextes' => $this->contextes($utilisateur),
            'derniers_repas' => $this->derniersRepas($utilisateur),
            'suspensions' => $this->suspensions($utilisateur),
            'journal_de_suivi' => $this->journal($utilisateur),
            ...$this->habitudes($utilisateur),
        ]);
    }

    /**
     * Contexte d'un conseil sur les objectifs (FR-69) : la situation et ce que
     * l'utilisateur mange réellement, sans le détail de ses repas.
     *
     * @return array<string, mixed>
     */
    public function pourObjectifs(User $utilisateur): array
    {
        return self::sansVides([
            'profil' => $this->profil($utilisateur, avecDepart: true),
            'objectif_en_vigueur' => $this->objectifs($utilisateur)[0] ?? null,
            'poids' => $this->poids($utilisateur),
            'mensurations' => $this->mensurations($utilisateur),
            'calories' => $this->calories($utilisateur),
            'proteines' => $this->proteines($utilisateur),
        ]);
    }

    /**
     * Contexte d'une proposition de menu : ce qui guide le choix des plats.
     * Ni pesées ni journal : le budget de l'objectif les résume.
     *
     * @return array<string, mixed>
     */
    public function pourMenu(User $utilisateur): array
    {
        return self::sansVides([
            'profil' => $this->profil($utilisateur),
            'objectif_en_vigueur' => $this->objectifs($utilisateur)[0] ?? null,
            'aliments_frequents' => $this->alimentsFrequents($utilisateur),
            ...$this->habitudes($utilisateur),
        ]);
    }

    /**
     * Aliments de la table de référence à faire reconnaître par le modèle
     * (FR-25), sans leurs valeurs : Miam les applique ensuite. Avec une
     * description, seuls ceux qui partagent un mot avec elle, les plus proches
     * d'abord ; sans (photo), les plus récemment modifiés.
     *
     * @return list<array{nom: string, pour_100: bool, cuillere: bool, portion: ?string}> `pour_100` : quantité en g, ml ou cuillères admise ; `cuillere` : la portion est une cuillère ; `portion` : ce que vaut une pièce ou portion, `null` si non admise
     */
    public function alimentsConnus(User $utilisateur, ?string $description = null): array
    {
        $aliments = $utilisateur->referenceFoods()
            ->withoutGlobalScope('utilisateur_courant')
            ->latest('updated_at')
            ->latest('id')
            ->when($description === null, fn ($requete) => $requete->limit($this->aliments))
            ->get();

        if ($description !== null) {
            $mots = self::mots($description);
            $aliments = $aliments
                ->map(fn (ReferenceFood $aliment): array => ['aliment' => $aliment, 'communs' => count(array_intersect(self::mots($aliment->label), $mots))])
                ->filter(fn (array $candidat): bool => $candidat['communs'] > 0)
                ->sortByDesc('communs')
                ->take(min($this->aliments, self::ALIMENTS_PROCHES))
                ->pluck('aliment');
        }

        return $aliments
            ->sortBy('normalized_label')
            ->map(fn (ReferenceFood $aliment): array => [
                'nom' => $aliment->label,
                'pour_100' => $aliment->kcal_per_100 !== null,
                'cuillere' => $aliment->kcal_per_unit !== null && $aliment->cuillere() !== null,
                'portion' => $aliment->kcal_per_unit === null ? null : ($aliment->unit_label ?? '1 portion'),
            ])
            ->values()
            ->all();
    }

    /**
     * Mots significatifs d'un texte, sans accents ni pluriel.
     *
     * @return list<string>
     */
    private static function mots(string $texte): array
    {
        $mots = preg_split('/[^a-z]+/', Str::lower(Str::ascii($texte))) ?: [];
        $mots = array_map(fn (string $mot): string => strlen($mot) > 3 ? rtrim($mot, 'sx') : $mot, $mots);

        return array_values(array_unique(array_filter($mots, fn (string $mot): bool => strlen($mot) >= 3 && ! in_array($mot, self::MOTS_IGNORES, true))));
    }

    /**
     * @return array<string, mixed>
     */
    private function profil(User $utilisateur, bool $avecDepart = false): array
    {
        $profil = $utilisateur->profile()->withoutGlobalScope('utilisateur_courant')->first();

        if ($profil === null) {
            return [];
        }

        return [
            'age' => $profil->birthdate->age,
            'sexe' => $profil->sex?->libelle(),
            'taille_cm' => $profil->height_cm,
            'activite' => $profil->activity_level?->libelle(),
            'contraintes_medicales' => $profil->medical_constraints,
            'allergies' => $profil->allergies,
            'preferences_alimentaires' => $profil->food_preferences,
            ...($avecDepart ? [
                'debut_du_suivi' => $profil->start_date?->toDateString(),
                'poids_de_depart_kg' => self::nombre($profil->start_weight_kg),
            ] : []),
        ];
    }

    /**
     * Objectif en vigueur en tête, puis les précédents, bornés.
     *
     * @return list<array<string, mixed>>
     */
    private function objectifs(User $utilisateur): array
    {
        return $utilisateur->goals()
            ->withoutGlobalScope('utilisateur_courant')
            ->latest('effective_from')
            ->latest('id')
            ->limit(1 + self::AUTRES_OBJECTIFS)
            ->get()
            ->map(fn (Goal $objectif): array => [
                'depuis' => $objectif->effective_from->toDateString(),
                'poids_cible_kg' => self::nombre($objectif->target_weight_kg),
                'rythme_kg_par_semaine' => self::nombre($objectif->target_rate_kg_per_week),
                'budget_kcal_par_jour' => $objectif->daily_calorie_budget,
                'calories_visees_par_jour' => $objectif->calorie_target_kcal,
                'proteines_g_par_jour' => $objectif->protein_target_g,
                'proteines_minimum_g_par_jour_en_moyenne' => $objectif->protein_minimum_g,
            ])
            ->all();
    }

    /**
     * Tendance calculée par {@see WeightTrend} (mêmes règles que le tableau de
     * bord, suspensions exclues) et dernières pesées.
     *
     * @return array<string, mixed>
     */
    private function poids(User $utilisateur): array
    {
        $aujourdhui = CarbonImmutable::today();
        $debut = $aujourdhui->subWeeks(self::SEMAINES);
        $tendance = new WeightTrend(
            $utilisateur->weighIns()->withoutGlobalScope('utilisateur_courant')->where('measured_on', '>=', $debut->toDateString())->get(),
            $utilisateur->suspensionPeriods()->withoutGlobalScope('utilisateur_courant')->get(),
        );
        $moyennes = [];

        for ($semaine = 0; $semaine < self::SEMAINES; $semaine++) {
            $jour = $aujourdhui->subWeeks($semaine);
            $moyennes[$jour->toDateString()] = $tendance->moyenneMobile($jour);
        }

        return [
            'pente_kg_par_semaine_sur_'.Tendance::JOURS_PENTE.'_jours' => $tendance->pente($aujourdhui->subDays(Tendance::JOURS_PENTE - 1), $aujourdhui),
            'moyenne_mobile_7_jours_kg' => $moyennes,
            'dernieres_pesees' => $this->dernieresPesees($utilisateur),
        ];
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function dernieresPesees(User $utilisateur): array
    {
        return $utilisateur->weighIns()
            ->withoutGlobalScope('utilisateur_courant')
            ->latest('measured_on')
            ->latest('id')
            ->limit($this->pesees)
            ->get()
            ->map(fn (WeighIn $pesee): array => [
                'date' => $pesee->measured_on->toDateString(),
                'poids_kg' => self::nombre($pesee->weight_kg),
                'masse_grasse_pct' => self::nombre($pesee->body_fat_pct),
                'masse_musculaire_pct' => self::nombre($pesee->muscle_mass_pct),
                'note' => $pesee->note,
            ])
            ->all();
    }

    /**
     * Dernière valeur de chaque mensuration et écart avec la plus ancienne des
     * {@see self::JOURS_MENSURATIONS} jours qui la précèdent. Les masses grasses
     * saisies avec une pesée sont comprises.
     *
     * @return array<string, array<string, mixed>>
     */
    private function mensurations(User $utilisateur): array
    {
        $mensurations = [];

        foreach (['tour_de_taille_cm' => TypeMesure::TourDeTaille, 'masse_grasse_pct' => TypeMesure::MasseGrasse] as $cle => $type) {
            $mesures = Mensurations::toutes($utilisateur, $type);

            if ($mesures->isEmpty()) {
                continue;
            }

            ['date' => $date, 'valeur' => $valeur] = $mesures->last();
            $debut = CarbonImmutable::parse($date)->subDays(self::JOURS_MENSURATIONS)->toDateString();
            ['date' => $dateDebut, 'valeur' => $valeurDebut] = $mesures->first(fn (array $mesure): bool => $mesure['date'] >= $debut);

            $mensurations[$cle] = [
                'date' => $date,
                'valeur' => (float) $valeur,
                ...($dateDebut === $date ? [] : ['ecart' => round((float) $valeur - (float) $valeurDebut, 1), 'ecart_depuis_le' => $dateDebut]),
            ];
        }

        return $mensurations;
    }

    /**
     * Budget et consommation du jour et de la semaine, totaux des derniers
     * jours, calculés par {@see DailyBalance}.
     *
     * @return array<string, mixed>
     */
    private function calories(User $utilisateur): array
    {
        $aujourdhui = CarbonImmutable::today();
        $bilan = new DailyBalance(
            $utilisateur->goals()->withoutGlobalScope('utilisateur_courant')->get(),
            $utilisateur->meals()
                ->withoutGlobalScope('utilisateur_courant')
                ->whereBetween('eaten_at', [$aujourdhui->subDays(self::JOURS_CALORIES), $aujourdhui->endOfDay()])
                ->get(['id', 'user_id', 'eaten_at', 'estimated_kcal']),
        );
        $totaux = array_filter(
            $bilan->caloriesParJour(),
            fn (string $jour): bool => $jour < $aujourdhui->toDateString(),
            ARRAY_FILTER_USE_KEY,
        );

        return [
            'aujourd_hui' => [
                'consommees' => $bilan->caloriesDuJour($aujourdhui),
                'restantes' => $bilan->restantDuJour($aujourdhui),
            ],
            'semaine_en_cours' => [
                'consommees' => $bilan->caloriesDeLaSemaine($aujourdhui),
                'budget' => $bilan->budgetHebdomadaire($aujourdhui),
                'restantes' => $bilan->restantDeLaSemaine($aujourdhui),
            ],
            'moyenne_des_jours_saisis' => $totaux === [] ? null : (int) round(array_sum($totaux) / count($totaux)),
            'total_par_jour_saisi' => $totaux,
        ];
    }

    /**
     * Protéines moyennes des derniers jours complets, calculées par {@see NutrientIntake}.
     *
     * @return array<string, mixed>
     */
    private function proteines(User $utilisateur): array
    {
        $recent = $this->apportsRecents($utilisateur, [Nutriment::Proteines])[Nutriment::Proteines->value];

        return $recent['moyenne'] === null ? [] : self::decrireLApport($recent);
    }

    /**
     * Glucides, lipides et fibres, de même (FR-85) ; sans assez de jours complets,
     * leur nombre est donné sans moyenne, pour que l'assistant ne conclue pas.
     *
     * @return array<string, array<string, mixed>>
     */
    private function autresNutriments(User $utilisateur): array
    {
        $apports = [];

        foreach ($this->apportsRecents($utilisateur, Nutriment::deduits()) as $nutriment => $recent) {
            if ($recent['complets'] + $recent['incomplets'] > 0) {
                $apports[Nutriment::from($nutriment)->cleOfficielle()] = $recent['complets'] < NutrientIntake::JOURS_POUR_JUGER
                    ? ['moyenne' => 'inconnue : trop peu de jours complets', 'jours_complets' => $recent['complets']]
                    : self::decrireLApport($recent);
            }
        }

        return $apports;
    }

    /**
     * @param  array{moyenne: ?int, complets: int, estimes: int, incomplets: int}  $recent
     * @return array<string, mixed>
     */
    private static function decrireLApport(array $recent): array
    {
        return [
            'moyenne_g_par_jour_sur_'.NutrientIntake::JOURS_MOYENNE.'_jours' => $recent['moyenne'],
            'jours_complets' => $recent['complets'],
            'dont_jours_en_partie_estimes' => $recent['estimes'],
        ];
    }

    /**
     * @param  non-empty-list<Nutriment>  $nutriments
     * @return array<value-of<Nutriment>, array{moyenne: ?int, complets: int, estimes: int, incomplets: int}>
     */
    private function apportsRecents(User $utilisateur, array $nutriments): array
    {
        $aujourdhui = CarbonImmutable::today();
        $repas = $utilisateur->meals()
            ->withoutGlobalScope('utilisateur_courant')
            ->whereBetween('eaten_at', [$aujourdhui->subDays(NutrientIntake::JOURS_MOYENNE), $aujourdhui])
            ->get(NutrientIntake::COLONNES);
        $suspensions = $utilisateur->suspensionPeriods()->withoutGlobalScope('utilisateur_courant')->get();
        $apports = [];

        foreach ($nutriments as $nutriment) {
            $apports[$nutriment->value] = (new NutrientIntake($repas, $suspensions, NutrientEstimator::pourUtilisateur($utilisateur, $nutriment), $nutriment))->moyenneRecente($aujourdhui);
        }

        return $apports;
    }

    /**
     * Impact des contextes sociaux calculé par {@see ContextImpact} ; vide si
     * aucun repas de la période n'en porte.
     *
     * @return list<array<string, mixed>>
     */
    private function contextes(User $utilisateur): array
    {
        $aujourdhui = CarbonImmutable::today();
        $debut = $aujourdhui->subWeeks(self::SEMAINES);
        $lignes = ContextImpact::parContexte(
            $utilisateur->meals()
                ->withoutGlobalScope('utilisateur_courant')
                ->where('eaten_at', '>=', $debut)
                ->get(['id', 'user_id', 'eaten_at', 'estimated_kcal', 'context_tag']),
            $debut,
            $aujourdhui,
        );

        unset($lignes[ContextImpact::cle(null)]);

        return array_values(array_map(fn (array $ligne): array => [
            'contexte' => $ligne['contexte'],
            'repas_par_semaine' => $ligne['par_semaine'],
            'kcal_moyennes_par_repas' => $ligne['moyenne_kcal'],
            'ecart_avec_un_repas_sans_contexte' => $ligne['ecart_moyen'],
        ], $lignes));
    }

    /**
     * Les aliments d'un repas remplacent sa description, qu'ils détaillent.
     *
     * @return list<array<string, mixed>>
     */
    private function derniersRepas(User $utilisateur): array
    {
        return $utilisateur->meals()
            ->withoutGlobalScope('utilisateur_courant')
            ->with('items')
            ->latest('eaten_at')
            ->latest('id')
            ->limit($this->repas)
            ->get()
            ->map(fn (Meal $repas): array => [
                'quand' => $repas->eaten_at->format('Y-m-d H:i'),
                'moment' => $repas->moment,
                'kcal' => $repas->estimated_kcal,
                'contexte' => $repas->context_tag,
                'contenu' => $repas->items->isEmpty()
                    ? $repas->description
                    : $repas->items->map(fn (MealItem $ligne): string => trim(sprintf(
                        '%s%s : %d kcal',
                        $ligne->label,
                        $ligne->quantity !== null ? ' ('.self::nombre($ligne->quantity).' '.$ligne->unit.')' : '',
                        $ligne->kcal,
                    )))->implode(' ; '),
            ])
            ->all();
    }

    /**
     * Décisions et constats récents, dont les conclusions des bilans.
     *
     * @return list<array<string, mixed>>
     */
    private function journal(User $utilisateur): array
    {
        return $utilisateur->journalEntries()
            ->withoutGlobalScope('utilisateur_courant')
            ->latest('entered_on')
            ->latest('id')
            ->limit(self::ENTREES_JOURNAL)
            ->get()
            ->map(fn (JournalEntry $entree): array => [
                'date' => $entree->entered_on->toDateString(),
                'texte' => Str::limit($entree->body, self::LONGUEUR_ENTREE),
            ])
            ->all();
    }

    /**
     * Suspensions de la période des synthèses, en cours ou à venir.
     *
     * @return list<array<string, mixed>>
     */
    private function suspensions(User $utilisateur): array
    {
        return $utilisateur->suspensionPeriods()
            ->withoutGlobalScope('utilisateur_courant')
            ->where('ends_on', '>=', CarbonImmutable::today()->subWeeks(self::SEMAINES)->toDateString())
            ->latest('starts_on')
            ->limit(10)
            ->get()
            ->map(fn (SuspensionPeriod $suspension): array => [
                'du' => $suspension->starts_on->toDateString(),
                'au' => $suspension->ends_on->toDateString(),
                'motif' => $suspension->reason,
            ])
            ->all();
    }

    /**
     * Libellés mangés au moins deux fois sur la période, les plus fréquents d'abord.
     *
     * @return list<string>
     */
    private function alimentsFrequents(User $utilisateur): array
    {
        return MealItem::query()
            ->whereIn('meal_id', $utilisateur->meals()
                ->withoutGlobalScope('utilisateur_courant')
                ->where('eaten_at', '>=', CarbonImmutable::today()->subDays(self::JOURS_ALIMENTS_FREQUENTS))
                ->select('id'))
            ->pluck('label')
            ->groupBy(fn (string $libelle): string => ReferenceFood::normaliser($libelle))
            ->filter(fn ($libelles): bool => $libelles->count() >= 2)
            ->sortByDesc(fn ($libelles): int => $libelles->count())
            ->take(self::ALIMENTS_FREQUENTS)
            ->map(fn ($libelles): string => (string) $libelles->first())
            ->values()
            ->all();
    }

    /**
     * Changements d'habitudes acquis et analyse des habitudes. L'analyse
     * restée au plan proposé n'apprend rien : elle est omise.
     *
     * @return array<string, mixed>
     */
    private function habitudes(User $utilisateur): array
    {
        $analyse = trim((string) $utilisateur->habitAnalysis()->withoutGlobalScope('utilisateur_courant')->value('body'));
        $sansEspaces = fn (string $texte): string => (string) preg_replace('/\s+/u', '', $texte);

        return [
            'habitudes_acquises' => $utilisateur->acquiredHabitChanges()
                ->withoutGlobalScope('utilisateur_courant')
                ->latest('changed_on')
                ->limit(self::HABITUDES_ACQUISES)
                ->get()
                ->map(fn (AcquiredHabitChange $changement): array => [
                    'depuis' => $changement->changed_on->toDateString(),
                    'changement' => $changement->description,
                ])
                ->all(),
            'analyse_des_habitudes' => $sansEspaces($analyse) === $sansEspaces(HabitAnalysis::MODELE)
                ? null
                : Str::limit($analyse, self::LONGUEUR_ANALYSE, ' […] (suite non transmise)'),
        ];
    }

    /**
     * Retire, à tous les niveaux, les valeurs `null`, les textes et les listes vides.
     *
     * @param  array<mixed>  $donnees
     * @return array<mixed>
     */
    private static function sansVides(array $donnees): array
    {
        $donnees = array_map(fn (mixed $valeur): mixed => is_array($valeur) ? self::sansVides($valeur) : $valeur, $donnees);

        $remplies = array_filter($donnees, fn (mixed $valeur): bool => $valeur !== null && $valeur !== '' && $valeur !== []);

        return array_is_list($donnees) ? array_values($remplies) : $remplies;
    }

    /**
     * Décimal de la base (« 92.50 ») en nombre (92.5), `null` conservé.
     */
    private static function nombre(?string $valeur): ?float
    {
        return $valeur === null ? null : (float) $valeur;
    }
}
