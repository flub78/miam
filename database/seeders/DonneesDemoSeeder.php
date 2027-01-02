<?php

namespace Database\Seeders;

use App\Enums\ActivityLevel;
use App\Enums\Sex;
use App\Enums\TypeMesure;
use App\Models\BodyMeasurement;
use App\Models\Goal;
use App\Models\JournalEntry;
use App\Models\Meal;
use App\Models\Profile;
use App\Models\Review;
use App\Models\SuspensionPeriod;
use App\Models\TrackingSettings;
use App\Models\User;
use App\Models\WeighIn;
use App\Services\CalorieBudget;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Laraskel\Users\Database\Seeders\DemoSeeder;
use Random\Engine\Mt19937;
use Random\Randomizer;

/**
 * Données de démonstration de Miam : trois mois de suivi pour le compte
 * utilisateur de démonstration, de quoi alimenter tous les graphiques du tableau
 * de bord (poids, IMC, tendance, calories par jour, budget, contextes).
 *
 * Les dates sont relatives au jour du chargement et le tirage aléatoire est
 * déterministe. Idempotent : relancer `laraskel:demo` efface puis recrée les
 * données de ce compte, sans toucher à celles des autres.
 */
class DonneesDemoSeeder extends Seeder
{
    /**
     * Compte de démonstration (créé par le DemoSeeder de laraskel-users) qui reçoit les données.
     */
    public const EMAIL = 'utilisateur@demo.laraskel.test';

    /**
     * Durée du suivi, en jours, jusqu'à aujourd'hui inclus.
     */
    public const JOURS_DE_SUIVI = 90;

    /**
     * Durée de l'historique des repas, en jours, jusqu'à aujourd'hui inclus.
     */
    public const JOURS_DE_REPAS = 60;

    private const POIDS_DE_DEPART = 92.0;

    /**
     * Plats types par moment : libellé, quantité, unité, kcal.
     *
     * @var array<string, list<list<array{0: string, 1: int, 2: string, 3: int}>>>
     */
    private const MENUS = [
        'Petit-déjeuner' => [
            [['Pain complet', 80, 'g', 200], ['Beurre', 10, 'g', 75], ['Confiture', 20, 'g', 50], ['Café', 1, 'pièce', 2]],
            [['Flocons d\'avoine', 50, 'g', 185], ['Lait demi-écrémé', 200, 'ml', 92], ['Banane', 1, 'pièce', 105]],
            [['Yaourt nature', 125, 'g', 70], ['Muesli', 40, 'g', 150], ['Pomme', 1, 'pièce', 80], ['Jus d\'orange', 150, 'ml', 66]],
        ],
        'Déjeuner' => [
            [['Poulet rôti', 150, 'g', 240], ['Riz basmati cuit', 180, 'g', 230], ['Haricots verts', 150, 'g', 45], ['Huile d\'olive', 10, 'ml', 90], ['Yaourt aux fruits', 125, 'g', 120]],
            [['Saumon', 130, 'g', 270], ['Pommes de terre vapeur', 200, 'g', 160], ['Brocolis', 150, 'g', 50], ['Compote', 100, 'g', 70]],
            [['Salade composée', 1, 'portion', 450], ['Pain', 50, 'g', 135], ['Fromage', 30, 'g', 120]],
            [['Pâtes cuites', 220, 'g', 290], ['Sauce bolognaise', 150, 'g', 210], ['Parmesan', 15, 'g', 60], ['Clémentine', 2, 'pièce', 70]],
        ],
        'Goûter' => [
            [['Pomme', 1, 'pièce', 80], ['Amandes', 20, 'g', 120]],
            [['Carré de chocolat noir', 3, 'pièce', 150]],
        ],
        'Dîner' => [
            [['Soupe de légumes', 300, 'ml', 120], ['Omelette', 1, 'portion', 220], ['Pain complet', 40, 'g', 100], ['Fromage blanc', 100, 'g', 75]],
            [['Steak haché 5 %', 125, 'g', 170], ['Purée', 200, 'g', 180], ['Salade verte', 1, 'portion', 30], ['Poire', 1, 'pièce', 85]],
            [['Quiche lorraine', 1, 'portion', 420], ['Salade verte', 1, 'portion', 30], ['Vinaigrette', 15, 'ml', 70]],
            [['Pizza', 1, 'portion', 750], ['Bière', 330, 'ml', 140]],
        ],
    ];

    /**
     * Repas pris hors de la maison : moment, contexte, libellé, kcal.
     *
     * @var list<array{0: string, 1: string, 2: string, 3: int}>
     */
    private const SORTIES = [
        ['Déjeuner', 'restaurant', 'Menu du jour au restaurant', 1150],
        ['Dîner', 'famille', 'Repas de famille', 1300],
        ['Dîner', 'amis', 'Apéritif dînatoire entre amis', 1250],
        ['Déjeuner', 'travail', 'Repas d\'équipe', 950],
    ];

    private Randomizer $aleatoire;

    public function run(): void
    {
        $utilisateur = User::query()->where('email', self::EMAIL)->first();

        if ($utilisateur === null) {
            $this->call(DemoSeeder::class);
            $utilisateur = User::query()->where('email', self::EMAIL)->firstOrFail();
        }

        $this->aleatoire = new Randomizer(new Mt19937(2026));
        $aujourdhui = CarbonImmutable::today();
        $debut = $aujourdhui->subDays(self::JOURS_DE_SUIVI - 1);

        DB::transaction(function () use ($utilisateur, $aujourdhui, $debut): void {
            $this->effacer($utilisateur);

            $profil = $this->creer($utilisateur, new Profile([
                'birthdate' => $aujourdhui->subYears(45)->subMonths(5)->toDateString(),
                'sex' => Sex::Homme,
                'height_cm' => 178,
                'start_weight_kg' => self::POIDS_DE_DEPART,
                'start_date' => $debut->toDateString(),
                'activity_level' => ActivityLevel::Leger,
            ]));

            $vacances = $this->creer($utilisateur, new SuspensionPeriod([
                'starts_on' => $aujourdhui->subDays(50)->toDateString(),
                'ends_on' => $aujourdhui->subDays(44)->toDateString(),
                'reason' => 'Vacances',
            ]));

            $poids = $this->creerPesees($utilisateur, $debut, $aujourdhui, $vacances);

            // tour de taille et masse grasse, toutes les trois semaines
            foreach ([84 => 101.0, 63 => 100.0, 42 => 100.5, 21 => 98.5, 0 => 97.0] as $joursAvant => $tourDeTaille) {
                $this->creer($utilisateur, new BodyMeasurement(['kind' => TypeMesure::TourDeTaille, 'measured_on' => $aujourdhui->subDays($joursAvant)->toDateString(), 'value' => $tourDeTaille]));
            }

            foreach ([84 => 31.2, 63 => 30.6, 42 => 30.9, 21 => 29.4, 0 => 28.5] as $joursAvant => $masseGrasse) {
                $this->creer($utilisateur, new BodyMeasurement(['kind' => TypeMesure::MasseGrasse, 'measured_on' => $aujourdhui->subDays($joursAvant)->toDateString(), 'value' => $masseGrasse]));
            }

            $this->creerObjectif($utilisateur, $profil, $debut, self::POIDS_DE_DEPART, 0.5);
            $reajustement = $aujourdhui->subDays(30);
            $this->creerObjectif($utilisateur, $profil, $reajustement, $poids[$reajustement->toDateString()] ?? self::POIDS_DE_DEPART, 0.75);

            $this->creerRepas($utilisateur, $aujourdhui->subDays(self::JOURS_DE_REPAS - 1), $aujourdhui, $vacances);

            // un bilan est dû depuis deux jours, pour montrer le rappel
            $this->creer($utilisateur, new TrackingSettings(['next_review_on' => $aujourdhui->subDays(2)->toDateString()]));
            $this->creer($utilisateur, new JournalEntry(['entered_on' => $reajustement->toDateString(), 'body' => 'Rythme visé porté à 0,75 kg par semaine : les vacances sont passées, la perte a repris.']));
            $this->creer($utilisateur, new JournalEntry(['entered_on' => $aujourdhui->subDays(10)->toDateString(), 'body' => 'Je remplace le chocolat du goûter par un fruit et des amandes.']));
        });
    }

    /**
     * Retire les données de suivi du compte (les cascades SQL emportent les lignes de repas).
     */
    private function effacer(User $utilisateur): void
    {
        foreach ([JournalEntry::class, Review::class, TrackingSettings::class, Meal::class, WeighIn::class, BodyMeasurement::class, Goal::class, SuspensionPeriod::class, Profile::class] as $modele) {
            $modele::query()->withoutGlobalScope('utilisateur_courant')->where('user_id', $utilisateur->id)->delete();
        }

        Storage::disk(Meal::DISQUE_PHOTOS)->deleteDirectory(Meal::dossierPhotos($utilisateur->id));
    }

    /**
     * @template TModele of Model
     *
     * @param  TModele  $modele
     * @return TModele
     */
    private function creer(User $utilisateur, Model $modele): Model
    {
        $modele->setAttribute('user_id', $utilisateur->id);
        $modele->save();

        return $modele;
    }

    /**
     * Pesées quasi quotidiennes : perte d'environ 0,5 kg par semaine, bruit de
     * ± 0,4 kg, reprise de poids pendant les vacances puis retour à la tendance.
     *
     * @return array<string, float> poids par date
     */
    private function creerPesees(User $utilisateur, CarbonImmutable $debut, CarbonImmutable $aujourdhui, SuspensionPeriod $vacances): array
    {
        $poids = [];

        for ($jour = $debut, $rang = 0; $jour->lessThanOrEqualTo($aujourdhui); $jour = $jour->addDay(), $rang++) {
            $tendance = self::POIDS_DE_DEPART - 0.5 * $rang / 7;
            $joursApresVacances = (int) $vacances->ends_on->diffInDays($jour, false);

            if ($vacances->couvre($jour)) {
                $tendance += 0.25 * ((int) $vacances->starts_on->diffInDays($jour) + 1);
            } elseif ($joursApresVacances > 0 && $joursApresVacances <= 14) {
                $tendance += 1.75 * (1 - $joursApresVacances / 14);
            }

            $poids[$jour->toDateString()] = round($tendance + $this->aleatoire->getFloat(-0.4, 0.4), 1);

            if ($rang === 0 || $jour->isSameDay($aujourdhui) || $this->aleatoire->getInt(1, 100) <= 85) {
                $this->creer($utilisateur, new WeighIn(['measured_on' => $jour->toDateString(), 'weight_kg' => $poids[$jour->toDateString()]]));
            }
        }

        return $poids;
    }

    private function creerObjectif(User $utilisateur, Profile $profil, CarbonImmutable $effetLe, float $poids, float $rythme): void
    {
        $poidsCible = 80.0;
        $budget = CalorieBudget::calculer($profil, $poids, $rythme, $effetLe)->budget;

        $this->creer($utilisateur, new Goal([
            'effective_from' => $effetLe->toDateString(),
            'target_weight_kg' => $poidsCible,
            'target_rate_kg_per_week' => $rythme,
            'daily_calorie_budget' => $budget,
            'calorie_target_kcal' => max($budget - 150, CalorieBudget::plancher($profil->sex)),
            'protein_target_g' => 110,
            'protein_minimum_g' => 90,
            'indicative_target_date' => CalorieBudget::dateCibleIndicative($poids, $poidsCible, $rythme, $effetLe)?->toDateString(),
        ]));
    }

    /**
     * Trois repas par jour (parfois un goûter), une sortie par semaine environ,
     * repas plus copieux pendant les vacances ; aujourd'hui, seulement le matin et le midi.
     */
    private function creerRepas(User $utilisateur, CarbonImmutable $debut, CarbonImmutable $aujourdhui, SuspensionPeriod $vacances): void
    {
        $heures = ['Petit-déjeuner' => '07:45', 'Déjeuner' => '12:30', 'Goûter' => '16:30', 'Dîner' => '19:45'];

        for ($jour = $debut; $jour->lessThanOrEqualTo($aujourdhui); $jour = $jour->addDay()) {
            $moments = $jour->isSameDay($aujourdhui)
                ? ['Petit-déjeuner', 'Déjeuner']
                : array_merge(['Petit-déjeuner', 'Déjeuner'], $this->aleatoire->getInt(1, 100) <= 35 ? ['Goûter'] : [], ['Dîner']);
            $sortie = $vacances->couvre($jour) || $this->aleatoire->getInt(1, 100) <= 15
                ? $this->aleatoire->pickArrayKeys(self::SORTIES, 1)[0]
                : null;

            foreach ($moments as $moment) {
                $heure = $jour->setTimeFromTimeString($heures[$moment]);

                if ($sortie !== null && self::SORTIES[$sortie][0] === $moment) {
                    [, $contexte, $libelle, $kcal] = self::SORTIES[$sortie];
                    $this->enregistrerRepas($utilisateur, $heure, $moment, $libelle, [[$libelle, 1, 'portion', $kcal]], $vacances->couvre($jour) ? 'vacances' : $contexte);

                    continue;
                }

                $plats = self::MENUS[$moment][$this->aleatoire->getInt(0, count(self::MENUS[$moment]) - 1)];
                $this->enregistrerRepas($utilisateur, $heure, $moment, implode(', ', array_column($plats, 0)), $plats, $vacances->couvre($jour) ? 'vacances' : null);
            }
        }
    }

    /**
     * @param  list<array{0: string, 1: int, 2: string, 3: int}>  $plats
     */
    private function enregistrerRepas(User $utilisateur, CarbonImmutable $heure, string $moment, string $description, array $plats, ?string $contexte): void
    {
        $repas = $this->creer($utilisateur, new Meal([
            'eaten_at' => $heure,
            'moment' => $moment,
            'description' => $description,
            'estimated_kcal' => array_sum(array_column($plats, 3)),
            // environ 20 % de l'énergie, à 4 kcal par gramme
            'protein_g' => round(array_sum(array_column($plats, 3)) * 0.2 / 4, 1),
            'context_tag' => $contexte,
        ]));

        foreach ($plats as [$libelle, $quantite, $unite, $kcal]) {
            $repas->items()->create([
                'label' => $libelle,
                'quantity' => $quantite,
                'unit' => $unite,
                'kcal' => $kcal,
                'protein_g' => round($kcal * 0.2 / 4, 1),
                // part courante de l'énergie : 45 % de glucides, 32 % de lipides, 3 % de fibres
                'carb_g' => round($kcal * 0.45 / 4, 1),
                'fat_g' => round($kcal * 0.32 / 9, 1),
                'fiber_g' => round($kcal * 0.03 / 2, 1),
            ]);
        }
    }
}
