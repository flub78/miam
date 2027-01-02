# Plan d'implémentation — Suivi de poids et de calories (Miam)

- **Statut** : vivant
- **Date** : 2026-09-02
- **PRD lié** : [suivi-poids-calories.md](../prds/suivi-poids-calories.md)
- **Note de design liée** : [suivi-poids-calories.md](../design/suivi-poids-calories.md)
- **Documents liés** : Laraskel — `doc/design/distribution-packages.md`,
  `doc/development/guide-application-derivee.md`, `doc/todo.md` §2 (priorisation des briques),
  `doc/prds/gestion-utilisateurs-roles.md`, `doc/prds/interface-llm.md`

Le plan suit l'ordre des lots de la note de design §8. Chaque lot livre son code, ses tests
et sa documentation utilisateur. On coche au fil de l'avancement ; on met à jour ce fichier,
sans document de synthèse à côté (`.ai/rules/doc.md`).

---

## 1. Principe : Miam avance au rythme de Laraskel

Miam ne recode aucune brique transverse : elle les `require` en packages Composer et les
étend **par composition** (note de design §2, guide de l'application dérivée). Plusieurs
lots sont donc **bloqués tant que la brique correspondante n'est pas extraite de
`laraskel` en package consommable**. Un lot n'est *validable* que lorsque ses prérequis
Laraskel sont mergés et disponibles via `composer require`.

Le travail Laraskel correspondant est suivi dans `laraskel/doc/todo.md` §2 et ses propres
plans — ce plan-ci ne fait que **pointer la dépendance et son état**, il ne pilote pas le
développement du socle.

### 1.1 Dépendances Laraskel — vue d'ensemble

| Brique Laraskel | Requise par | État au 2026-11-19 | Nature |
|---|---|---|---|
| `laraskel-core` (macros d'audit, conventions, page de santé) | tous les lots | **Disponible**, consommée en path repository | — |
| Trait `TracksAuthor` (`created_by` / `updated_by` depuis `Auth::id()`) | Lot 1 → 5 | **Disponible** : `Laraskel\Users\Models\Concerns\TracksAuthor` (brique `laraskel-users`) | — |
| **Gestion utilisateurs + rôles** (Fortify, `spatie/permission`, modèle `User` extensible, panel Filament d'administration, cycle de vie des comptes) | Lot 1 | **Disponible** : package dédié `flub78/laraskel-users` (`laraskel/doc/plans/socle-auth-roles.md`) | — |
| Socle Filament (panels, installation, thème charte) | Lot 1 → 5 | **Tranché** : Filament et le panel d'administration viennent de la brique users ; le **panel utilisateur** est créé dans Miam (la brique n'en fournit pas) | — |
| **Visualisation graphique** (widgets de graphiques Filament / Chart.js, sélecteur de période) | Lot 2 | **Disponible** (Lots 1 et 2) : `flub78/laraskel-charts` (`laraskel/doc/plans/brique-graphiques.md`) — bandes de zones, unité dans l'infobulle, rafraîchissement après écriture | — |
| **Stockage d'image** — disque privé + URL signée (sous-ensemble minimal, pas la médiathèque) | Lot 3 | Réalisable sans brique avec `Storage` natif (§ Lot 3, option A) ; brique optionnelle si extraite d'ici là | Léger |
| **Pont LLM** (Prism, entrée image, prompts, journalisation, coûts) | Lot 4 | **Disponible** (Lots 1 et 2) : `flub78/laraskel-llm` (`laraskel/doc/plans/brique-llm.md`) — fournisseur de repli et données sensibles à venir (Lot 3 de la brique) | Léger (compléments) |
| Signalement à la connexion (bannière « bilan dû ») | Lot 5 | Réalisable dans Miam (contrôle au login + notification Filament) ; s'aligner sur `prds/navigation-dashboards.md` si un mécanisme générique arrive | Léger |

### 1.2 Conventions d'implémentation (rappel)

- **Isolation par utilisateur** : toute table du domaine porte `user_id` ; un trait
  `AppartientAUtilisateur` (global scope Eloquent sur l'utilisateur courant + affectation
  automatique à la création + policy) est appliqué à tous les modèles du domaine. Aucune
  vue inter-utilisateurs, y compris pour l'administrateur (FR-5).
- **Colonnes d'audit** : `$table->auditColumns()` / `dropAuditColumns()` sur chaque
  nouvelle table (`.ai/rules/migrations.md`).
- **Français** partout dans le code (commentaires, PHPDoc, messages, chaînes UI).
- **Jamais d'échec silencieux** : chaque action rend son résultat visible, messages
  d'erreur descriptifs (`.ai/rules/app.md`).
- **Tests** : `DatabaseTransactions`, jamais `RefreshDatabase` ; données montées par
  factories, nettoyées ; assertions uniquement sur les données créées (`.ai/rules/tests.md`).
- **IHM** : *resources* et *pages* Filament, widgets de graphiques pour les
  visualisations (note de design §6).
- **Calculs dérivés** : services dédiés, jamais de colonne ni de vue matérialisée
  (note de design §4).

---

## Lot 0 — Fondations Miam

**Objectif.** Mettre en place ce qui est transverse à tous les lots fonctionnels.

**Dépendances Laraskel.** `laraskel-core` (fait). Le reste de ce lot n'est **pas
bloquant** et peut démarrer immédiatement.

- [x] Consommer `flub78/laraskel-core` en path repository.
- [x] Page d'accueil à la charte graphique.
- [x] PRD et note de design (avec diagrammes) rédigés et commités.
- [x] Classe de base de test (`Tests\TestCase`) : applique `RefreshDatabase` sur SQLite
      en mémoire (aligné sur laraskel ; la règle `DatabaseTransactions` de
      `.ai/rules/tests.md` ne vise que l'exécution contre une base partagée). Squelette
      « monte / nettoie ses données » documenté dans le PHPDoc de `Tests\TestCase`.
- [x] Trait `App\Models\Concerns\AppartientAUtilisateur` : global scope
      `utilisateur_courant` sur `user_id = Auth::id()` (ne filtre pas hors contexte
      authentifié), affectation automatique de `user_id` à la création, relation
      `user()`. `AppartientAUtilisateurTest` (deux utilisateurs, aucune fuite).
- [x] Politique d'autorisation générique : classe abstraite
      `App\Policies\PolitiqueProprietaire` (un utilisateur n'agit que sur ses lignes).
      Les policies concrètes l'étendent et sont associées à leur modèle par convention
      de nommage (auto-découverte Laravel) — enregistrées avec chaque modèle du domaine
      (Lot 1 et suivants). `PolitiqueProprietaireTest`.
- [x] Régénération des diagrammes opérationnelle (`vendor/bin/laraskel-puml`, brique
      `laraskel-dev`) ; `--check` ajouté au réflexe de commit documentation (`CLAUDE.md`).
- [x] `doc/users/README.md` : sommaire de la documentation utilisateur, à compléter lot
      par lot.
- [ ] _(ultérieur)_ Suite de tests minimale contre une base **persistante** (SQLite
      fichier) : vérifier qu'au moins un test passe — la base est correctement installée
      et configurée. Objectif de fumée, pas une reprise de toute la couverture par type
      de base.

**Tests.**
- [x] `AppartientAUtilisateurTest` — isolation stricte entre deux utilisateurs.
- [x] `PolitiqueProprietaireTest` — un utilisateur n'agit que sur ses lignes.
- [x] La suite existante (`LaraskelCoreTest`, `PageAccueilTest`) reste verte.

**Documentation utilisateur.**
- [x] `doc/users/README.md` (sommaire).

---

## Lot 1 — Comptes et profil

**Objectif.** Un administrateur crée des comptes ; l'utilisateur définit son mot de
passe, renseigne son profil et l'historique de ses changements d'habitudes acquis.

**Couvre.** FR-1, FR-2, FR-3, FR-4, FR-5. Début de CU-5.

**Dépendances Laraskel — disponibles** (brique `flub78/laraskel-users`, mode d'emploi :
`laraskel/doc/development/guide-application-derivee.md` § « Consommer la brique users »).

| Attendu de Laraskel | Détail attendu |
|---|---|
| Brique **gestion utilisateurs + rôles** en package | Modèle `User` de base **extensible par composition** ; Fortify (connexion, mot de passe oublié, lien de première connexion) ; `spatie/laravel-permission` avec rôles plats `admin` / `utilisateur` ; panel Filament d'administration des comptes (création, activation / désactivation, déclenchement d'une réinitialisation) ; commande de création d'un administrateur. |
| Décision de découpage | `laraskel-users` dédié **ou** intégration à `laraskel-core` (décision Laraskel, `todo.md` §2). Miam s'adapte au nom de package retenu. |
| Socle Filament | Installation, configuration d'un **panel utilisateur** (distinct du panel d'administration), thème aligné sur la charte. Fourni par la brique ou à installer dans Miam — à trancher côté Laraskel. |
| Trait `TracksAuthor` | Remplissage `created_by` / `updated_by` depuis `Auth::id()` (annoncé par `.ai/rules/migrations.md` comme fourni par le package cœur). |

> Écarts entre l'attendu et la brique livrée, à traiter au démarrage du lot :
> - rôles : la brique crée `admin` / `user` (pas `utilisateur`) ; publier
>   `config/authorization.php` pour ajuster le catalogue ;
> - inscription libre : active par défaut dans la brique ; Miam (comptes créés par
>   l'administrateur) publie `config/laraskel-users.php` et retire
>   `Features::registration()` de `fortify.features`. Ne pas publier `config/fortify.php`
>   (la brique fixe alors elle-même les réglages Fortify).
>
> Le parcours « l'administrateur crée le compte sans mot de passe, le titulaire reçoit un
> lien » et l'action « Envoyer un lien de mot de passe » sont fournis par la brique
> (Lot 6 de `laraskel/doc/plans/socle-auth-roles.md`).

**Étapes.**
- [x] `composer require flub78/laraskel-users:@dev` ;
      vérifier l'auto-découverte (`php artisan about`, panels visibles).
- [x] `App\Models\User` **étend** le `User` de la brique (composition) ; y accrocher les
      relations du domaine (ajoutées au fil des lots) et le rôle `utilisateur` par
      défaut à la création.
- [x] Migration `profiles` : `user_id` unique, `birthdate`, `sex`, `height_cm`,
      `start_weight_kg`, `start_date`, `activity_level` (enum), `medical_constraints`,
      `allergies`, `food_preferences` + `auditColumns()`.
- [x] Migration `acquired_habit_changes` : `user_id`, `changed_on`, `description` +
      `auditColumns()`.
- [x] Modèles `Profile`, `AcquiredHabitChange` avec `AppartientAUtilisateur`, casts,
      factories.
- [x] Enum `App\Enums\ActivityLevel` — échelle fermée de niveaux. **Options de barème**
      (à confirmer, cf. PRD §9) :
      - sédentaire 1,2 · léger 1,375 · modéré 1,55 · soutenu 1,725 · intense 1,9
        (barème Harris-Benedict classique, **retenu par défaut**) ;
      - variante à 4 niveaux (1,2 / 1,375 / 1,55 / 1,725) si « intense » n'est pas utile.
      Le profil stocke le **niveau**, pas le facteur.
- [x] Page Filament « Mon profil » (panel utilisateur) : formulaire, `height_cm` et
      `birthdate` requis (nécessaires au budget), reste optionnel ; message explicite si
      un champ requis manque.
- [x] *Resource* « Changements d'habitudes acquis » : liste + création.
- [x] Vérifier l'isolation : un utilisateur ne voit jamais le profil d'un autre ;
      l'administrateur non plus (FR-5).

**Réalisation (2026-11-19).**
- Barème `ActivityLevel` : 5 niveaux (option par défaut) ; enum `Sex` ajoutée pour
  Mifflin-St Jeor (Lot 2).
- Rôle : on garde `user` (nom de la brique), attribué à tout compte créé sans rôle. Le
  formulaire d'administration de la brique resynchronise les rôles saisis : laissé vide,
  il retire `user`. L'administrateur choisit donc le rôle ; une valeur par défaut du
  champ serait une évolution de `laraskel-users` (à proposer côté Laraskel).
- Inscription libre retirée (`config/laraskel-users.php` publié seul) ; retour après
  connexion sur `/app`.
- Panel utilisateur `app` (`/app`, panel par défaut) **sans page de connexion Filament** :
  l'écran de connexion est celui de Fortify (brique), qui refuse un compte désactivé avec
  un message explicite ; l'écran Filament n'affiche qu'un refus générique.
- Profil = **page** d'édition de l'unique profil (créé au premier enregistrement) plutôt
  qu'une *Resource* (liste inutile pour une ligne unique).
- Traductions Laravel `lang/fr` reprises de Laraskel (messages de validation en français).
- Exclusion PHPStan provisoire et surcouche `phpstan.neon` retirées.

**Tests.**
- [x] Feature : création de compte par l'administrateur → l'utilisateur définit son mot
      de passe → connexion au panel utilisateur.
- [x] Feature : désactivation d'un compte → connexion refusée avec message ;
      réactivation → connexion rétablie.
- [x] Feature : CRUD du profil ; champs requis manquants → message descriptif.
- [x] Feature : isolation profil / changements d'habitudes entre deux utilisateurs et
      vis-à-vis de l'administrateur.
- [x] Unitaire : `ActivityLevel` — libellés et facteurs.

**Documentation utilisateur.**
- [x] `doc/users/comptes.md` — première connexion, rôle de l'administrateur.
- [x] `doc/users/profil.md` — renseigner son profil, changements d'habitudes.

---

## Lot 2 — Objectifs, budget calorique, pesées et courbes

**Objectif.** L'utilisateur fixe un objectif (budget calculé ou saisi), pèse son poids
et lit l'évolution de son poids et de son IMC.

**Couvre.** FR-6 à FR-14, FR-28, FR-29, FR-32 à FR-36, FR-59 à FR-61. CU-2, CU-4.

**Dépendances Laraskel — disponibles** (brique `flub78/laraskel-charts`, Lots 1 et 2 ;
mode d'emploi : `laraskel/doc/development/guide-application-derivee.md` § « Consommer
la brique graphiques » ; démo `/admin/demo/graphiques` en mode démo) : widget
`Graphique`, sélecteur de période, états vide / erreur, bandes de zones (FR-29), unité
dans l'infobulle (FR-34), évènement de rafraîchissement (FR-32). Correctif à merger
dans `laraskel` : couleur par point appliquée au contour (points de suspension
grisés, FR-36).

**Étapes — objectifs et budget.**
- [x] Migration `goals` (historisée) : `user_id`, `effective_from`, `target_weight_kg`,
      `target_rate_kg_per_week`, `daily_calorie_budget`, `protein_target_g`,
      `indicative_target_date` + `auditColumns()`. Pas de mise à jour en place : un
      changement crée une ligne (FR-9).
- [x] Migration `tracking_settings` : `user_id` unique, `review_interval_days`,
      `next_review_on` + `auditColumns()` (l'intervalle et la date active servent au
      Lot 5 ; la table est créée ici car liée au profil de suivi).
- [x] Modèles `Goal`, `TrackingSettings` (+ `AppartientAUtilisateur`, factories) ;
      accès à l'objectif courant = ligne `effective_from` la plus récente.
- [x] Service `App\Services\CalorieBudget` : métabolisme de base Mifflin-St Jeor ×
      facteur d'activité (`ActivityLevel`) − déficit déduit du rythme visé (FR-6).
      Expose le détail : métabolisme de base, maintenance estimée, déficit, budget
      (FR-7).
- [x] Écran Filament « Objectifs » : affiche le calcul détaillé et la mention
      « estimation de départ » ; l'utilisateur accepte la valeur proposée ou saisit
      budget / rythme / poids cible / protéines (FR-8) ; historique consultable (FR-9) ;
      date cible indicative calculée + mention « non contractuelle » (FR-10).

**Étapes — pesées et suspensions.**
- [x] Migration `weigh_ins` : `user_id`, `measured_on`, `weight_kg`, `body_fat_pct`,
      `muscle_mass_pct`, `note` + `auditColumns()`.
- [x] Migration `suspension_periods` : `user_id`, `starts_on`, `ends_on`, `reason` +
      `auditColumns()`.
- [x] Modèles `WeighIn`, `SuspensionPeriod` (+ trait, factories).
- [x] Service `WeightTrend` : moyenne mobile 7 jours (FR-13), pente kg/semaine sur une
      période (FR-14), **exclusion des intervalles de suspension** (FR-61).
- [x] Service `Bmi` : IMC + zone de corpulence OMS à partir du poids courant et de la
      taille (FR-29).
- [x] *Resource* Filament « Pesées » : saisie (date par défaut aujourd'hui, modifiable,
      antérieure possible), correction, suppression (FR-11, FR-12).
- [x] *Resource* Filament « Périodes de suspension » : déclaration (dates + motif) ;
      pendant une suspension aucune saisie n'est demandée et aucune alarme n'est émise
      (FR-59, FR-60) ; les données saisies quand même sont conservées mais exclues des
      pentes (FR-61).

**Étapes — visualisations.**
- [x] Widget « Courbe de poids » : points de pesée, moyenne mobile 7 j, ligne du poids
      cible (FR-28).
- [x] Widget « Courbe d'IMC » : bandes de couleur des zones OMS, repère du poids cible
      (FR-29).
- [x] Sélecteur de période commun (4 semaines / 3 mois / tout) (FR-35).
- [x] Détail d'un point au survol / tap (FR-34).
- [x] Périodes de suspension distinguées visuellement, sans rupture trompeuse (FR-36) :
      points grisés, moyenne mobile continue (choix et alternatives : note de design §4).
- [x] Rafraîchissement automatique après toute écriture de pesée (FR-32).
- [x] Rendu vérifié sur smartphone et PC (FR-33) — contrôle navigateur : PC fait ; smartphone (émulation 390×844) fait le 2026-12-04.

**Tests.**
- [x] Unitaire `CalorieBudget` : valeurs de référence (homme / femme, plusieurs
      niveaux d'activité, plusieurs rythmes) ; détail cohérent avec le budget.
- [x] Unitaire `WeightTrend` : moyenne mobile, pente, exclusion d'une période de
      suspension.
- [x] Unitaire `Bmi` : frontières des zones OMS.
- [x] Feature : historisation d'un changement d'objectif (ancienne ligne conservée).
- [x] Feature : CRUD pesées, saisie antérieure, isolation entre utilisateurs.
- [x] Feature : une pesée créée pendant une suspension est exclue de la pente mais
      visible dans la liste.
- [x] Feature/rendu : les widgets se peuplent des seules données de l'utilisateur.
- [x] Unitaire / Feature : écran « Objectifs » (proposition, profil incomplet, refus
      hors bornes), suspensions (CRUD, dates incohérentes), tendance (`Tendance`).

**Documentation utilisateur.**
- [x] `doc/users/objectifs.md` — budget calculé, ajustement manuel, historique.
- [x] `doc/users/pesees.md` — saisir une pesée, lire la courbe et la tendance.
- [x] `doc/users/suspension.md` — déclarer une période de suspension.

---

## Lot 3 — Journal alimentaire et table de référence (saisie manuelle)

**Objectif.** Enregistrer des repas et gérer la table de référence calorique **sans
assistant** : les calories sont saisies à la main. L'estimation LLM arrive au Lot 4.

**Couvre.** FR-17, FR-18, FR-19, FR-20, FR-22 à FR-27, FR-30, FR-31, FR-50, FR-64.

**Dépendances Laraskel — légères.**

| Besoin | Options |
|---|---|
| Photo attachée à un repas, servie de façon privée (FR-19) | **Option A (retenue)** : disque Laravel privé (`storage/app/private` ou disque `s3` privé selon l'environnement), chemin stocké sur `meals.photo_path`, accès par route à **URL signée** temporaire. Aucun package. **Option B** : brique « stockage d'image » Laraskel si elle est extraite d'ici là (sous-ensemble de `mediatheque.md`). **Option C** : `spatie/medialibrary` — **écartée** (note de design §7, PRD §5.2). |
| Widgets calories/jour et budget hebdomadaire (FR-30, FR-31) | Brique visualisation (déjà requise au Lot 2) + **ligne de repère sur un graphique en barres** (série en pointillés tracée en ligne), ajoutée à `laraskel-charts` pour les repères budget et maintenance. |

**Étapes.**
- [x] Migration `reference_foods` : `user_id`, `label`, `kcal_per_100`, `kcal_per_unit`,
      `unit_label` + `auditColumns()` (une des deux valeurs kcal renseignée).
- [x] Migration `meals` : `user_id`, `eaten_at`, `moment`, `description`,
      `estimated_kcal`, `context_tag`, `note`, `photo_path` + `auditColumns()`.
- [x] Migration `meal_items` : `meal_id`, `reference_food_id` nullable, `label`,
      `quantity`, `unit`, `kcal` + `auditColumns()`.
- [x] Modèles `ReferenceFood`, `Meal`, `MealItem` (+ trait sur les modèles portant
      `user_id`, factories). `moment` = liste ouverte (enum souple ou chaîne validée
      contre une liste extensible : petit-déjeuner, déjeuner, collation, dîner, apéro,
      goûter, dessert…).
- [x] Amorçage de `reference_foods` depuis `calories_reference.md` de `pdp` :
      - [x] importer le fichier `pdp` dans `database/data/` (jeu de données de
            référence) : `database/data/calories_reference.md`, 244 aliments par
            100 g/ml et 51 par pièce ;
      - [x] seeder / écouteur exécuté **à la création d'un compte** (FR-27) ;
      - [x] commande d'amorçage rétroactif pour les comptes déjà créés.
- [x] Service `App\Services\DailyBalance` : budget restant du jour (budget quotidien −
      repas du jour) et budget hebdomadaire (somme des budgets des jours − repas de la semaine)
      (FR-17, FR-31).
- [x] Logique table de référence :
      - [x] à l'enregistrement d'un repas, un aliment avec quantité précise absent de la
            table y est ajouté sans confirmation (FR-23) ;
      - [x] un aliment déjà présent recevant une valeur nettement différente est
            **ajusté**, jamais dupliqué (FR-24) — seuil retenu : ± 15 %, ajustement à
            la moyenne de l'ancienne et de la nouvelle valeur (note de design §4).
- [x] *Resource* Filament « Repas » : CRUD (correction, suppression, date antérieure —
      FR-20) ; `moment` et `context_tag` (FR-18) ; lignes de repas (aliment / quantité /
      unité / kcal) saisies à la main ; **budget restant du jour affiché avant
      enregistrement** (FR-17) ; upload photo → disque privé, URL signée, suppression de
      la photo sans supprimer le repas (FR-19).
- [x] *Resource* Filament « Table de référence » : consultation, correction,
      suppression, tri et filtre par libellé (FR-26).
- [x] Widget « Calories par jour » : barres de la somme quotidienne, couleur selon
      l'écart au budget (vert près du budget → rouge près de la maintenance), lignes de
      repère « budget » et « maintenance » (FR-30).
- [x] Widget « Budget hebdomadaire » : cumul de la semaine face à la somme des budgets des jours (FR-31).
- [x] Vue « Contexte » : sur une période choisie, fréquence et impact calorique cumulé
      des repas par `context_tag` (FR-50).
- [x] Widget « Calories de la semaine » : total de chaque jour par moment de repas (FR-64).
- [x] Anneau du budget du jour (FR-17) et repas en cartes colorées par moment.
- [x] Rafraîchissement automatique des widgets après écriture d'un repas (FR-32).
- [x] Rendu vérifié sur smartphone et PC (FR-33) — émulation 390×844 et 1 280 px.
- [x] Données de démonstration : `Database\Seeders\DonneesDemoSeeder`, inscrit au catalogue
      Laraskel (`laraskel:demo`), remplit le compte `utilisateur@demo.laraskel.test` de
      trois mois de suivi (profil, deux objectifs, pesées, une suspension, repas détaillés
      avec contextes) pour que tous les graphiques aient du contenu ; idempotent, dates
      relatives au jour du chargement.
- [x] Habillage commun (design §6.1) : charte unique `resources/css/charte.css` appliquée
      à la page d'accueil, aux panels `/app` et `/admin` (thème Filament commun) et aux
      écrans de laraskel-users (`stylesheets`) ; logo `public/images/logo-miam.svg`.
      Dépend des réglages `stylesheets`, `brand_with_name` et `admin_panel.vite_theme`
      ajoutés à laraskel-users.
- [x] Contexte harmonisé à l'enregistrement : un contexte déjà employé, aux majuscules et
      aux espaces près, garde son orthographe (vue « Contextes » et filtre non scindés).
- [x] Fuseau de l'application à l'heure de Paris (`APP_TIMEZONE`, design §1) : l'heure
      proposée, le moment probable et la limite « pas dans le futur » d'un repas sont
      justes, y compris juste après minuit (constat de la revue de la PR #4).
- [x] Jauge de l'IMC actuel (FR-29) : widget `JaugeImc`, placé avant la courbe d'IMC,
      sur la moyenne mobile 7 jours ; s'appuie sur la jauge à zones de laraskel-charts
      (`JeuDeDonnees::jaugeAZones`).

**Tests.**
- [x] Unitaire `DailyBalance` : budget restant jour et semaine, avec et sans repas.
- [x] Feature : CRUD repas, photo (upload + URL signée + suppression photo seule),
      isolation entre utilisateurs.
- [x] Feature : FR-23 (ajout auto d'un aliment pesé inconnu) et FR-24 (ajustement sans
      doublon) — cas nominal et cas limite du seuil.
- [x] Feature : amorçage de la table de référence à la création d'un compte ; commande
      rétroactive idempotente.
- [x] Feature/rendu : widgets calories/jour et hebdomadaire alimentés des seules
      données de l'utilisateur.
- [x] Feature : `laraskel:demo` remplit le compte de démonstration, graphiques non vides,
      relance sans doublon ni effet sur les autres comptes.
- [x] Feature : thème commun des deux panels, charte chargée sur la connexion après le
      style intégré, logo et nom ; rendu vérifié dans le navigateur (accueil, connexion,
      profil, `/app`, `/admin`).
- [x] Feature : contexte repris d'un contexte existant, sans mélange entre utilisateurs.
- [x] Feature : heure de Paris — repas de 0 h 15 accepté à 23 h 30 UTC, moment proposé.
- [x] Feature : jauge d'IMC (valeur, zones, graduations, texte), messages sans pesée ou
      sans taille, placée avant la courbe ; rendu vérifié dans le navigateur.

**Documentation utilisateur.**
- [x] `doc/users/repas.md` — enregistrer un repas, budget restant, photo, tags.
- [x] `doc/users/table-reference.md` — consulter et corriger la table de référence.
- [x] `doc/users/contexte.md` — lire la vue par tag de contexte.

---

## Lot 4 — Assistant : estimation, coaching, menus

**Objectif.** Brancher l'assistant LLM : estimation calorique par texte ou photo en une
opération, dialogue de coaching contextuel, proposition de menus.

**Couvre.** FR-15, FR-16, FR-21, FR-25 (réutilisation par l'assistant), FR-44 à FR-46,
FR-49, FR-52 à FR-55. CU-1, CU-6 (préparation).

**Dépendances Laraskel — disponibles** (brique `flub78/laraskel-llm`, mode d'emploi :
`laraskel/doc/development/guide-application-derivee.md` § « Consommer la brique LLM » ;
configuration : `laraskel/doc/users/assistant-llm.md`).

| Fourni par la brique (Lots 1 et 2) | Reste à ajouter à la brique |
|---|---|
| `Assistant::pour()` : gabarits Blade, **entrée image**, sortie structurée, journal `llm_echanges`, coût estimé, `EchecLlm` au message exploitable (mode dégradé), fournisseur `simulation` sans réseau ; plafonds de dépense, limites de débit, page des coûts, exécution en file d'attente | Fournisseur de repli et données sensibles (son Lot 3). |

> Le Lot 3 garantit un chemin manuel complet : Miam reste utilisable sans assistant.

**Étapes.**
- [x] `composer require flub78/laraskel-llm:@dev` (table `llm_echanges`) ; variables du
      fournisseur dans `.env.example`.
- [x] Vérifier les appels de bout en bout avec un vrai fournisseur (Anthropic,
      `claude-sonnet-5-5`, 2026-12-16) : estimation texte et image, coaching, proposition
      de menu. Corrigé à cette occasion : bornes `minimum`/`maximum` refusées dans les
      schémas (`SchemasAssistantTest`), température refusée par les modèles récents
      (brique), menu tronqué à 4 000 jetons (plafond porté à 16 000, troncature signalée
      par la brique). Après revue : coaching coupé à 1 024 jetons (plafond porté à 4 000),
      délai d'attente conseillé de 120 s, menu incomplet refusé.
- [x] `App\Assistant\AssistantContext` : données de l'utilisateur réduites à chaque
      demande (FR-45, design §5) — `pourCoaching()` (synthèses calculées, derniers repas
      et pesées), `pourMenu()` (profil, objectif, aliments fréquents, habitudes),
      `alimentsConnus()` (noms seuls) ; volumes dans `config/miam.php`
      (`MIAM_ASSISTANT_*`). Journal : à ajouter avec sa table (Lot 5).
- [x] Prompt système « diététicien / nutritionniste » repris des consignes de `pdp`
      (FR-44) : vue Blade versionnée `resources/views/prompts/dieteticien.blade.php`.
- [x] Cas d'usage typé **estimer un repas** (texte ou photo) : `App\Assistant\EstimationRepas`,
      réponse **structurée** `{ aliments: [{ libelle, quantite, unite, kcal_reference }],
      remarque }` traduite en lignes de repas ; calories calculées par Miam depuis la table
      de référence (FR-25), ou depuis la valeur estimée d'un aliment inconnu ; quantité
      corrigée → calories recalculées.
- [x] **« Nouveau repas » assisté (CU-1)** : action **Estimer avec l'assistant** dans le
      formulaire du Lot 3 (section « Description et photo », en tête) → aliments et total
      remplis, ajustables (retrait, correction) avec **recalcul du total et du budget
      restant** → moment, contexte, note → enregistrement **en une seule opération**,
      avec la logique table de référence du Lot 3 (design §5, alternative écartée).
- [x] **Mode dégradé** : assistant en erreur, non configuré (simulation) ou réponse vide →
      notification « Estimation impossible » avec la raison, formulaire manuel intact ;
      pas de rejeu différé.
- [x] Cas d'usage **dialogue de coaching** texte + image (FR-46) : `App\Assistant\Coaching`,
      page **Assistant** ; synthèse du suivi (`AssistantContext`) dans les consignes, derniers
      échanges repris dans le gabarit `coaching` (`MIAM_ASSISTANT_ECHANGES`) ; conversation
      non conservée, photo effacée après l'envoi ; réponse en Markdown, HTML neutralisé, images
      d'autres sites remplacées par un lien (`laraskel-markdown`).
- [x] Migration `habit_analyses` : `user_id` unique, `body` + `auditColumns()` ; page
      **Mon profil → Analyse des habitudes** (texte mis en forme, bouton Modifier et aperçu par
      `laraskel-markdown` ; plan proposé au premier accès, créée au premier enregistrement) ; transmise à l'assistant (FR-45, FR-49).
- [x] Migrations `weekly_menus` (`user_id`, `week_start` unique par utilisateur, `note`) et
      `menu_items` (`weekly_menu_id`, `day` 1 à 7, `moment`, `description`,
      `indicative_kcal`, `is_free_meal`) + `auditColumns()`.
- [x] *Resource* Filament « Menus de la semaine » : création manuelle (FR-52), repas
      libre hebdomadaire unique et non quantifié (FR-53), proposition par l'assistant à
      partir du profil / objectifs / préférences / saison puis édition (`PropositionMenu`,
      FR-54 ; jours hors budget et repas libre absent signalés), reprise d'un repas du menu dans « Nouveau repas » pré-rempli (FR-55).

**Tests.**
- [x] Mapping d'une réponse structurée → lignes de repas (unité inconnue, quantité
      nulle, ligne vide, table de référence prioritaire, total) — `EstimationRepasTest`,
      pont **mocké** (`Prism::fake()`), aucun appel réseau.
- [x] `AssistantContext` : données utiles à chaque demande, synthèses exactes, rien de
      vide, volumes bornés, utilisateur visé seul —
      `AssistantContextTest`.
- [x] Feature : mode dégradé — modèle non configuré, simulation, rien à estimer →
      message + formulaire manuel fonctionnel.
- [x] Feature : parcours CU-1 complet (pont mocké) — retrait d'un aliment recalcule le
      total et le budget ; enregistrement crée `Meal` + `MealItem` + met à jour la
      table de référence ; photo transmise au modèle. Rendu vérifié dans le navigateur.
- [x] Feature : coaching — contexte de l'utilisateur seul, suite de la conversation,
      historique borné, photo transmise puis effacée, HTML neutralisé, assistant
      indisponible (question gardée), nouvelle conversation — `CoachingTest`.
- [x] Feature : menus — semaine ramenée au lundi et unique, composition avec un seul
      repas libre, proposition (réponse nettoyée, budget contrôlé, remplacement, contexte et consignes
      transmis), assistant indisponible (menu inchangé), reprise ajustable d'un repas —
      `MenusTest`.
- [x] Feature : analyse des habitudes — création, modification sans doublon, document
      vide refusé, isolation entre comptes, présence dans le contexte de l'assistant —
      `AnalyseHabitudesTest`, `AssistantContextTest`.
- [x] Feature : isolation des menus (liste, page, reprise d'un repas d'autrui) — `MenusTest`.

**Documentation utilisateur.**
- [x] `doc/users/repas-photo.md` — enregistrer un repas par photo depuis le smartphone.
- [x] `doc/users/assistant.md` — dialoguer avec l'assistant, ce qu'il sait, ses limites.
- [x] `doc/users/menus.md` — planifier une semaine, repas libre, proposition assistée.
- [x] `doc/users/habitudes.md` — tenir l'analyse des habitudes.

---

## Lot 5 — Bilan périodique, journal de suivi, régularité, import et export

**Objectif.** Fermer la boucle de pilotage : bilan récurrent avec rappel et ajustement,
journal de suivi, suivi de la régularité, reprise et export de l'historique `pdp`.

**Couvre.** FR-37 à FR-43, FR-47, FR-48, FR-51, FR-56 à FR-58, FR-62, FR-63. CU-3, CU-5 (import),
CU-6 (croisement bilan / contexte).

**Dépendances Laraskel — légères.**

| Besoin | Options |
|---|---|
| Signalement « bilan dû » à la connexion (FR-37) | **Option A (retenue)** : contrôle dans Miam à l'entrée du panel + notification / bannière Filament, report sans blocage. **Option B** : s'appuyer sur un mécanisme générique de tableau de bord Laraskel (`prds/navigation-dashboards.md`) s'il est disponible. |

**Étapes.**
- [x] Migration `reviews` : `user_id`, `reviewed_on`, `period_start`,
      `observed_slope_kg_per_week`, `target_slope_kg_per_week`,
      `observed_maintenance_kcal`, `decision`, `conclusion`, `next_review_on` +
      `auditColumns()`.
- [x] Migration `journal_entries` : `user_id`, `entered_on`, `body`,
      `weigh_in_count_7d`, `meal_count_7d`, `review_id` nullable + `auditColumns()`.
- [x] Modèles `Review`, `JournalEntry` (+ trait, factories).
- [x] Service `App\Services\LoggingRegularity` : nombre de pesées / repas sur 7 jours
      glissants, détection d'une baisse marquée par rapport aux périodes précédentes,
      hors périodes de suspension (FR-48, FR-51).
- [x] Intervalle de bilan sur `tracking_settings` : **options de configuration** —
      valeur libre en jours (**retenu**, 7 à 90 j, défaut 21 j, 14–21 conseillés) ; ou choix
      contraint parmi 14 / 21 jours. `next_review_on` « active » y est maintenue.
- [x] Signalement à la connexion quand `next_review_on` est atteinte ou dépassée :
      proposition de faire le bilan tout de suite, report possible sans blocage (FR-37).
- [x] **Page Filament « Bilan » (CU-3)** : calcule la pente réelle (moyenne mobile 7 j
      via `WeightTrend`) sur la période écoulée et la compare au rythme visé (FR-38) ;
      si l'écart est significatif et persistant, propose un **ajustement du budget
      quotidien** — accepté / modifié / refusé, l'acceptation crée une **nouvelle ligne
      `goals`** (FR-39) ; invite à réévaluer la **maintenance estimée** (FR-40) ;
      exclut les périodes de suspension du calcul et peut décaler la date de bilan
      (FR-43) ; à la clôture, consigne une **entrée de journal** rattachée au bilan avec
      la régularité figée, et fixe `next_review_on` (typiquement +2 à 3 semaines)
      (FR-41).
- [x] *Resource* Filament « Journal de suivi » : entrées datées, la plus récente en
      premier, création manuelle ou issue d'un bilan (FR-47).
- [x] Indicateur de régularité de saisie visible + alarme sur baisse marquée, hors
      suspension (FR-51).
- [x] **Import et export de l'historique au format `pdp`** (livrés en premier) :
      - [x] migration `meals.protein_g` et champ facultatif « Protéines » du repas (FR-62) ;
      - [x] migrations `import_batches` (`user_id`, `kind`, `source_filename`,
            `rows_total`, `rows_imported`, `rows_skipped`, `rows_rejected`,
            `rows_rounded`) et `import_rejections` (`import_batch_id`, `line_no`, `raw`,
            `reason`) + `auditColumns()` ;
      - [x] lecture de `weight.csv` et `food.csv` : type reconnu aux en-têtes, virgule ou
            point-virgule, UTF-8 ou Windows-1252 (FR-56) ;
      - [x] lignes rejetées tracées avec un motif exploitable, sans interrompre l'import
            des lignes valides (FR-57) ;
      - [x] réimport sans doublon par **clé naturelle** et nombre d'occurrences (FR-58) ;
      - [x] export `weight.csv` et `food.csv` (FR-63) ;
      - [x] page Filament « Import et export » : dépôt du fichier, rapport du dernier
            import (totaux + lignes rejetées), téléchargement des exports.
      - `bodyfat.csv` et `waist.csv` de `pdp` : repris au lot 6.

**Tests.**
- [x] Unitaire `LoggingRegularity` : comptes sur 7 jours, détection de baisse,
      neutralisation pendant une suspension.
- [x] Feature : bilan complet (CU-3) — pente calculée, ajustement accepté → nouvelle
      ligne `goals`, entrée de journal créée avec régularité figée, `next_review_on`
      fixée.
- [x] Feature : signalement d'un bilan dû à la connexion ; report sans blocage.
- [x] Feature import / export : lignes valides importées, lignes invalides rejetées avec
      motif, réimport sans doublon (FR-58), export réimporté sans perte (FR-63), isolation
      par utilisateur.
- [x] Feature : entrée de journal manuelle ; ordre antéchronologique.

**Documentation utilisateur.**
- [x] `doc/users/bilan.md` — faire un bilan, accepter ou refuser un ajustement.
- [x] `doc/users/journal.md` — tenir le journal de suivi, lire la régularité.
- [x] `doc/users/import.md` — importer un historique, corriger les rejets, exporter.

### Lot 6 — Mensurations

**Couvre.** FR-65, FR-66, extension de FR-56 et FR-63.

- [x] Migration `body_measurements` (`user_id`, `kind`, `measured_on`, `value`, `note`) +
      `auditColumns()` ; modèle, politique et fabrique.
- [x] *Resource* Filament « Mensurations » : saisie, correction, suppression.
- [x] Courbe du rapport tour de taille / taille, sur l'écran et le tableau de bord.
- [x] Courbe de la masse grasse (mensurations et pesées), sur quatre zones selon
      le sexe et l'âge du profil.
- [x] Import et export de `waist.csv` et `bodyfat.csv`.
- [x] Tours de taille et masses grasses dans les données de démonstration.

**Tests.**
- [x] Feature : saisie, bornes selon la mesure, correction, suppression, isolation ; courbe
      (rapport, repère, suspension, données manquantes) ; import, rejets, réimport sans
      doublon et export des deux fichiers.

**Documentation utilisateur.**
- [x] `doc/users/mensurations.md`, `doc/users/import.md`.

### Lot 7 — Objectifs à deux niveaux

**Couvre.** FR-67 à FR-71.

- [x] Migration `goals` : `calorie_target_kcal`, `protein_minimum_g` ; formulaire et historique.
- [x] Conseil de l'assistant (`ConseilObjectifs`), repris ou non par l'utilisateur.
- [x] Calories visées dans l'anneau du jour, la semaine et le graphique des calories.
- [x] Encart « Protéines » du tableau de bord (`NutrientIntake`).
- [x] Bilan : commentaires, calories visées qui suivent le budget.
- [x] Assistant et menus : les deux niveaux transmis, contrôle des jours du menu.
- [x] Protéines dans la table de référence (table initiale et comptes existants complétés),
      sur les lignes d'un repas et dans l'estimation de l'assistant (FR-70).
- [x] Table officielle Ciqual 2025 (FR-71) : recherche dans un repas et dans la table de
      référence, estimation de l'assistant, protéines initiales remplacées si la correspondance est sûre.
- [x] Protéines estimées des repas enregistrés sans elles (FR-72, `NutrientEstimator`) : encart,
      bilan et contexte de l'assistant ; proposées à la saisie d'un aliment, recalculées avec la quantité.
- [x] Produits de marque par code-barres (Open Food Facts) : voir [Scan d'un produit](#hors-lot--scan-dun-produit).

**Tests.**
- [x] Feature : saisie et cohérence, conseil (reprise, refus, assistant absent), couleurs et
      moyennes, jours incomplets, protéines estimées, bilan, menus ; sans objectif souple, rien ne change.

**Documentation utilisateur.**
- [x] `doc/users/objectifs.md`, `repas.md`, `repas-photo.md`, `table-reference.md`, `bilan.md`, `menus.md`.

### Lots 8 à 10 — Suivi des glucides, lipides et fibres

**Objectif.** Suivre ces trois nutriments sans saisie supplémentaire, sans objectif à ce stade.

Principes communs :

- **Trois valeurs dès le départ** en base, même si seules les fibres sont mises en avant.
- **Généraliser plutôt que recopier** : le calcul des protéines sert aux quatre nutriments. Les
  services qui portent leur nom deviennent généraux, à comportement égal pour les protéines.
- **Inconnu n'est pas zéro**, et chaque nutriment est jugé à part : un aliment peut avoir ses
  fibres inconnues et ses glucides connus.
- **Rien de dérivé en base** : ni total du repas, ni estimation d'un repas ancien.

**Mesures préalables (2027-01-01).** Sur les 293 aliments de la table initiale, 244 ont une valeur
pour 100 g ; 61 correspondent sûrement à un aliment officiel, 107 ont un nom approchant. Sur la base
locale, 523 des 538 repas du compte principal n'ont qu'une description. Deux conséquences : la
correspondance automatique ne suffit pas à remplir la table (d'où les propositions de l'assistant,
lot 8), et la qualité de l'historique se vérifie avant de l'afficher (lot 10).

### Lot 8 — Nutriments dans la table de l'utilisateur

**Couvre.** FR-81, FR-82.

- [x] Note de design : modèle de données, généralisation des services, alternatives écartées ;
      diagramme de la base mis à jour.
- [x] Énumération `Nutriment` (protéines, glucides, lipides, fibres) : libellé, colonnes, maximum
      plausible, champ de la table officielle.
- [x] Migration `reference_foods` : `carb`, `fat` et `fiber`, chacun `_per_100` et `_per_unit`,
      `null` si inconnus ; annulation exacte.
- [x] `ReferenceFood` : lecture d'une valeur par nutriment et par unité, cuillères comprises.
- [x] Formulaire d'un aliment : trois valeurs pour 100 g et trois par portion, dans une section
      repliable ; remplies depuis la table officielle ; total de plus de 100 g pour 100 g refusé avec
      un message qui le chiffre.
- [x] Liste : colonnes affichées aussi dans « Ma table », sur grand écran ; `ListeAliments` lit les
      deux tables de la même façon.
- [x] Table initiale et comptes existants complétés quand `Ciqual::correspondance()` est sûre, sans
      écraser une valeur ; commande relançable, qui annonce le nombre d'aliments complétés et restants.
- [x] Action « Proposer les valeurs manquantes » : l'assistant propose par lots, l'utilisateur corrige
      puis accepte ligne par ligne ; assistant indisponible ou réponse invraisemblable : message clair,
      rien n'est enregistré.
- [x] Données de démonstration.

**Tests.**
- [x] Migration des données : valeurs reprises, corrections conservées, relance sans effet.
- [x] Feature : saisie, remplissage officiel, valeurs impossibles refusées, valeur inconnue distincte de
      zéro, isolation entre comptes.
- [x] Propositions de l'assistant : acceptées, corrigées, refusées, assistant absent.

**Documentation utilisateur.**
- [x] `doc/users/table-reference.md`.

**Fin du lot.** La table de l'utilisateur porte les trois valeurs ; repas et tableau de bord sont
inchangés. Livrable seul.

### Lot 9 — Nutriments dans les repas

**Couvre.** FR-83. **Dépend de** : lot 8.

- [x] Généraliser `NutrientEstimator` aux quatre nutriments, **sans changer les résultats des protéines** :
      ses tests existants passent sans modification de leurs valeurs attendues.
- [x] Migration `meal_items` : `carb_g`, `fat_g`, `fiber_g`, `null` si inconnus. Aucune colonne sur
      `meals` : les totaux sont calculés.
- [x] Formulaire d'un repas : valeurs calculées, affichées sous chaque aliment en une ligne ; recalcul au
      changement de quantité, d'unité ou de nom ; totaux du repas et aliments aux valeurs inconnues.
- [x] Ajout depuis la table officielle : les trois valeurs suivent.
- [x] Assistant : estimation (texte, photo) et discussion sur un repas rendent aussi les trois valeurs ;
      la table de l'utilisateur, puis la table officielle, priment. Contrôle de vraisemblance.
- [ ] Coût par estimation comparé avant et après, sur des estimations réelles. Avant : 0,023 $ en moyenne
      (15 estimations) ; surcoût attendu d'après la taille des réponses : environ 0,002 $.
- [x] Apprentissage (`ReferenceFoodLearning`) : mêmes règles que les protéines ; une valeur proposée
      d'après un nom approchant n'est pas apprise.
- [x] Carte du repas dans la liste : les trois totaux, sur une ligne.
- [x] Données de démonstration.

**Tests.**
- [x] Non-régression des protéines sur les repas existants.
- [x] Feature : calcul à la saisie, quantité et unité, valeur inconnue nommée, correction d'un repas
      ancien sans perte, estimation et discussion simulées, apprentissage.
- [x] Rendu vérifié sur smartphone : le formulaire ne demande aucune saisie de plus.

**Documentation utilisateur.**
- [x] `doc/users/repas.md`, `repas-photo.md`.

**Fin du lot.** Tout nouveau repas détaillé enregistre ses glucides, lipides et fibres. Livrable seul.

### Lot 10 — Historique, tableau de bord et assistant

**Couvre.** FR-84, FR-85, FR-45 (complété). **Dépend de** : lot 9.

- [x] **Vérifier d'abord l'estimation de l'historique** : pour chaque nutriment, part des repas estimables
      et comparaison de l'énergie des nutriments aux calories notées (aucun repas détaillé n'avait de
      description exploitable). Résultats consignés dans la note de design et **présentés à l'utilisateur**, qui décide
      d'afficher ou non l'historique de chaque nutriment.
- [x] Valeur supposée des aliments non reconnus, par nutriment, d'après des apports courants sourcés ;
      à défaut de source fiable, repas laissé inconnu.
- [x] Généraliser `NutrientIntake` : total du jour, moyenne des 7 derniers jours complets, part estimée,
      jours incomplets, suspensions exclues ; lecture des repas une seule fois pour les quatre nutriments.
- [x] Widget « Glucides, lipides et fibres » : fibres en premier, total du jour et moyenne, part estimée,
      trop peu de jours complets ; aucune couleur de jugement.
- [x] **Totaux du jour des quatre nutriments** (protéines, glucides, lipides, fibres) visibles ensemble sur le
      tableau de bord.
- [x] Contexte de l'assistant : moyennes et part estimée ; consigne de ne pas conclure sur des données
      incomplètes ni d'annoncer un objectif que l'utilisateur n'a pas fixé.

**Tests.**
- [x] Feature : repas détaillé, décrit, non reconnu ; un nutriment connu et l'autre non ; jour inachevé,
      suspension, trop peu de jours ; rafraîchissement après un repas ; contexte transmis à l'assistant.
- [x] Temps d'affichage du tableau de bord comparé avant et après, avec l'historique complet.
- [x] Rendu vérifié sur PC et smartphone.

**Documentation utilisateur.**
- [x] `doc/users/repas.md`, `assistant.md`.

**Hors périmètre des lots 8 à 10.** Objectifs, bilan périodique, menus, import et export CSV. Un objectif
de fibres est à reconsidérer après quelques semaines de suivi (PRD §9).

### Hors lot — Table officielle dans la table de référence

- [x] Onglets « Les deux » (par défaut), « Ma table » et « Table officielle », couleur selon l'origine,
      recherche commune sans accents ni pluriels (FR-79) ;
      tests ; `doc/users/table-reference.md`.

### Hors lot — Glucides, lipides et fibres

- [x] Extrait Ciqual complété, colonnes dans la table officielle (FR-80) ; tests ;
      `doc/users/table-reference.md`.

Suite : lots 8 à 10.

### Hors lot — À propos

- [x] Page « À propos » en fin de menu (FR-73) : phrase de synthèse, date et commit déployés
      (`VersionDeployee`, fichier écrit par `laraskel:deployer`) ; tests.

### Hors lot — Cuillères, protéines dans l'anneau, sauvegarde

- [x] Unités `cc` et `cs` : saisie, table de référence, estimation de l'assistant ; tests.
- [x] Protéines du jour au centre de l'anneau, et anneau intérieur vers la cible (FR-68) ; tests.
- [x] `php artisan miam:sauvegarder-base` : copie par SSH de la base de
      production (`--locale` : du poste) dans `sauvegardes/`, chiffrée si
      `MIAM_PASSWORD` est définie ; seule la copie chiffrée est versionnable ; tests.

### Hors lot — Une photo par plat, discussion sur un repas

- [x] Plusieurs photos par repas (`meals.photo_paths`), photo d'origine de chaque aliment
      (`meal_items.photo_path`) ; migration des photos existantes.
- [x] Estimations cumulées, limitées à ce qui est nouveau (FR-16) ; supprimer une photo retire
      ses aliments (FR-19) ; tests.
- [x] Discussion avec l'assistant dans le formulaire de repas (`CorrectionRepas`, FR-74) ; tests.
- [x] `doc/users/repas.md`, `repas-photo.md`.
- [x] Calories et protéines proportionnelles à la quantité, valeur par défaut rétablie en vidant
      le champ (FR-75) ; tests.
- [x] Calories et protéines recalculées au changement d'unité, ou signalées si la conversion est
      impossible (FR-75) ; tests ; `doc/users/repas.md`.
- [ ] Rendu vérifié dans un navigateur et sur smartphone.

### Hors lot — Test d'e-mail

- [x] Page **Test d'e-mail** du panel d'administration (FR-76), ajoutée par
      `AdministrationPlugin` ; tests ; `doc/users/comptes.md`.
- [ ] Rendu vérifié dans un navigateur, envoi réel vérifié en production.

### Hors lot — Saisie depuis le tableau de bord

- [x] Boutons **Repas**, **Pesée** et **Mensuration** en tête du tableau de bord
      (`TableauDeBord`), retour au tableau de bord après une saisie (FR-77) ; tests ;
      `doc/users/{repas,pesees,mensurations}.md`.
- [x] Retour au tableau de bord aussi après la correction d'un repas, d'une pesée ou
      d'une mensuration ; tests ; `doc/users/{repas,pesees,mensurations}.md`.
- [x] Encart « Dernier repas » en haut du tableau de bord (`DernierRepas`, FR-78) ; tests ;
      `doc/users/repas.md`.
- [ ] Rendu vérifié dans un navigateur et sur smartphone.

### Hors lot — Suspension dans le bilan

- [x] Pente mesurée dans chaque intervalle de suivi, sans le poids pris ou perdu pendant une
      suspension (FR-43, FR-61) ; trop peu de jours suivis signalés ; tests.
- [x] Semaines de suspension signalées dans le bilan ; tests ; `doc/users/bilan.md`, `suspension.md`.
- [ ] Rendu vérifié dans un navigateur et sur smartphone.

### Hors lot — Fiabilité de la maintenance observée

- [x] Maintenance calculée sur les 42 derniers jours, dont 35 hors suspension, raison affichée si
      elle manque (FR-40) ; tests.
- [x] Pas de conclusion sur la pente sous 21 jours de suivi ou trop tôt après un bilan (FR-38) ;
      pente des 42 derniers jours affichée à titre indicatif ; tests ; `doc/users/bilan.md`.
- [ ] Rendu vérifié dans un navigateur et sur smartphone.

### Hors lot — Parcours d'un objectif

- [x] Page en deux étapes : le but (poids cible, rythme) avec le budget calculé qui le suit, puis
      les valeurs quotidiennes ; tests.
- [x] Conseil de l'assistant reporté dans les champs, raisons affichées, retour aux valeurs
      précédentes, rythme proposé si le champ est vide (FR-69) ; tests.
- [x] Suppression d'un objectif, effet annoncé avant de confirmer (FR-9) ; tests.
- [x] `doc/users/objectifs.md` ; rendu vérifié dans un navigateur, sur PC et smartphone.

### Hors lot — Conversations avec l'assistant

- [x] Tables `conversations` et `conversation_messages`, échanges gardés par la page **Assistant**,
      reprise d'une conversation (FR-86) ; tests.
- [x] Page **Mes conversations** : recherche, titre, suppression d'une ou de toutes ; tests.
- [x] Texte des réponses absent du journal technique lu par l'administrateur ; test.
- [x] `doc/users/assistant.md`, schéma de données ; rendu vérifié dans un navigateur, PC et smartphone.

### Hors lot — Scan d'un produit

- [x] Brique `laraskel-scan` dans Laraskel : appareil photo, code-barres et QR code, saisie à la main.
- [x] Numéro de produit reconnu et vérifié (`CodeProduit`), table `food_barcodes` ; tests.
- [x] Recherche dans Open Food Facts, valeurs à vérifier, service en panne (FR-88) ; tests.
- [x] Bouton **Scanner un produit** dans un repas et dans la table, codes dans la fiche d'un aliment ; tests.
- [x] `doc/users/repas.md`, `doc/users/table-reference.md`, schéma de données ; rendu vérifié dans un
      navigateur avec un appareil photo simulé.
- [ ] Essai sur un vrai téléphone, avec de vrais emballages.

### Plus tard — Sauvegarde hors du serveur (idée, non planifiée)

Hors périmètre du [PRD](../prds/suivi-poids-calories.md). L'export individuel suffit pour un
usage personnel, mais il est manuel et [partiel](../users/import.md#exporter-ses-données). À
reprendre si d'autres personnes utilisent Miam, ou pour conserver l'historique complet.

- [ ] _(ultérieur)_ Script planifié sur un PC, qui récupère chaque nuit par SSH la base
      SQLite, les photos et le `.env` du serveur (secrets : copie à garder privée). La base
      passe par une copie faite par SQLite, jamais par une copie directe du fichier en service.
- [ ] _(ultérieur)_ Conserver 7 copies quotidiennes et une par mois ; signaler tout échec ;
      rattraper au démarrage une nuit où le PC était éteint.
- [ ] _(ultérieur)_ Essayer une restauration et en documenter les étapes.

---

## 3. Suivi des lots

| Lot | Périmètre | Prérequis Laraskel | État |
|---|---|---|---|
| 0 | Fondations Miam (test, isolation, doc) | `laraskel-core` (fait) | Fait (reste un test « base persistante » ultérieur) |
| 1 | Comptes et profil | Brique users/rôles + Filament + `TracksAuthor` | **Fait** (2026-11-19) |
| 2 | Objectifs, budget, pesées, courbes | Brique visualisation graphique | **Fait** (2026-11-27) |
| 3 | Journal alimentaire + table de référence (manuel) | Stockage image (léger) ; ligne de repère sur barres (`laraskel-charts`) | **Fait** (2026-12-04) |
| 4 | Assistant : estimation, coaching, menus | Brique `laraskel-llm` | **Fait** |
| 5 | Bilan, journal, régularité, import et export | Signalement connexion (léger) | **Fait** (2026-12-26) |
| 6 | Mensurations : tour de taille, masse grasse, import et export | — | **Fait** (2026-12-27) |
| 7 | Objectifs à deux niveaux, conseil de l'assistant | — | **Fait** (2026-12-27) |
| 8 | Glucides, lipides et fibres : table de l'utilisateur | — | **Fait** (2027-01-02) |
| 9 | Glucides, lipides et fibres : repas | — | **Fait** (2027-01-02) |
| 10 | Glucides, lipides et fibres : historique, tableau de bord, assistant | — | **Fait** (2027-01-02) |
