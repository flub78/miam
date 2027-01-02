# Note de design — Suivi de poids et de calories (Miam)

- **Statut** : vivant
- **Date** : 2026-09-01
- **Périmètre** : application Miam (v1 / MVP)
- **PRD lié** : [suivi-poids-calories.md](../prds/suivi-poids-calories.md)
- **Documents liés** : Laraskel — `doc/design/distribution-packages.md` (consommation des
  briques), `doc/design/socle-auth-roles.md` (auth/rôles/audit), `doc/prds/interface-llm.md`,
  `doc/prds/navigation-dashboards.md`, `README.md` §7 (visualisation)

Note d'architecture minimaliste : elle fixe le schéma de données, les briques Laraskel
consommées, la frontière avec l'assistant LLM et la séparation des responsabilités. Le
détail d'implémentation (classes, migrations, écrans) relève du plan `doc/plans/` et du
code.

---

## 1. Contexte et contraintes

- Application **web multi-utilisateur** bâtie sur Laraskel, données **en base** (là où
  `pdp` tenait des fichiers texte mono-utilisateur).
- **Mono-tenant** : une instance, plusieurs utilisateurs isolés. Pas de multi-tenant
  (PRD §5.2).
- **En ligne uniquement** : pas de mode hors-ligne ni de file d'attente locale
  (PRD §9). L'estimation par photo suppose une connexion au moment du repas.
- **Données de santé sensibles** (photos d'assiette, contraintes médicales, historique
  de poids) : isolation stricte par utilisateur (FR-5, y compris vis-à-vis de
  l'administrateur), et effacement complet à la demande (§7).
- **Heure de Paris** (`APP_TIMEZONE`, défaut `Europe/Paris`) : les utilisateurs sont en
  France ; l'heure des repas, le « jour » des budgets et des pesées et la limite « pas
  dans le futur » suivent l'heure locale, stockée telle quelle. *Écarté* : stocker en UTC
  et convertir par utilisateur (fuseau par compte), inutile tant que l'application ne
  vise qu'un pays.
- Le cœur transverse (auth, rôles, audit, graphiques, pont LLM) est **fourni par
  Laraskel** et consommé par composition — jamais recodé ni copié (§2).

## 2. Briques Laraskel consommées

| Brique | Rôle dans Miam | État |
|---|---|---|
| `laraskel-core` | Macros de schéma `auditColumns()`, conventions | **Consommée** (path repository) |
| `laraskel-users` | Comptes créés par l'administrateur, rôles plats `admin` / `user`, désactivation/réactivation, réinitialisation de mot de passe, panel d'administration Filament (FR-1, FR-2) | **Consommée** (Lot 1) → §2.1 |
| `laraskel-charts` | Courbes poids / IMC / calories, vue budget hebdomadaire (FR-28→FR-36) | **Disponible** (Laraskel `design/brique-graphiques.md`) |
| `laraskel-llm` | Estimation calorique texte + photo, assistant de coaching (FR-15, FR-16, FR-44→FR-46) | **Disponible** (Laraskel `design/brique-llm.md`) |
| `laraskel-settings` | Réglages de l'assistant modifiables par l'administrateur | **Disponible** (Laraskel `design/brique-configuration.md`) |
| `laraskel-markdown` | Analyse des habitudes, réponses de l'assistant (FR-44, FR-49). Texte seul : `laraskel-media` n'est pas installée | **Consommée** (Laraskel `design/brique-markdown.md`) |
| `laraskel-scan` | Lecture du code d'un emballage (FR-87) | **Consommée** (Laraskel `design/brique-scan.md`) |
| **stockage d'image** | Photo attachée à un repas (FR-19) — **pas** la médiathèque complète (PRD §5.2) | Sous-ensemble minimal, cf. §7 |

### 2.1 La brique utilisateurs/rôles

Miam n'a aucune fonction utile sans comptes. Laraskel a extrait cette brique en package
dédié `flub78/laraskel-users` (Fortify + `spatie/laravel-permission` + modèle `User` +
panel d'administration Filament, cf. `socle-auth-roles.md`).

**Retenu.** Miam la `require` et **étend `User` par composition** (`class User extends
Laraskel\Users\Models\User`) pour y accrocher les relations du domaine (§3), le rôle
`user` par défaut et l'accès au panel utilisateur (tout compte actif).

**Pages d'administration de Miam** (test d'e-mail, FR-76) : ajoutées au panel de la brique par
`AdministrationPlugin`, déclaré sous son tag de plugins.

**Connexion.** Le panel utilisateur n'a pas de page de connexion Filament : un visiteur
non authentifié est renvoyé vers l'écran Fortify de la brique, qui refuse un compte
désactivé avec un message explicite. L'alternative, la page de connexion Filament du
panel, est écartée : elle ne donne qu'un refus générique (« identifiants invalides »)
pour un compte désactivé.

### Alternatives écartées

| Option | Raison de l'écart |
|---|---|
| Recoder l'authentification et les rôles dans Miam | Duplique ce que le socle doit fournir ; contraire à la raison d'être de Laraskel. |
| Copier les fichiers de la brique depuis `laraskel/app/` vers Miam | Rompt la propagation des mises à jour (cf. `distribution-packages.md`). |
| Démarrer Miam avant l'extraction, avec un `User` maison provisoire | Migration douloureuse ensuite (FK `created_by`/`updated_by`, `spatie` déjà câblés sur un autre modèle). |

## 3. Schéma de données

![Schéma de données](diagrams/miam-schema-donnees.png)
*Conventions des diagrammes : [PlantUML](https://github.com/flub78/laraskel/blob/main/packages/dev/doc/conventions-plantuml.md#entité-association).*

Toutes les tables du domaine portent les colonnes d'audit (`created_at`/`updated_at`,
`created_by`/`updated_by`) via `auditColumns()` ; `users` est fournie par la brique
Laraskel et exemptée (`.ai/rules/migrations.md`).

Décisions de modélisation :

- **Isolation par utilisateur.** Chaque table du domaine porte `user_id`. Une *global
  scope* Eloquent (ou une policy systématique) restreint tout accès aux lignes de
  l'utilisateur courant ; l'administrateur n'y échappe pas (FR-5).
- **Objectif historisé** (`goals`). Un changement d'objectif crée une **nouvelle ligne**
  (`effective_from` + valeurs) ; l'objectif courant est la ligne la plus récente. Pas de
  mise à jour en place, pas de table d'historique séparée (FR-9). Une ligne se supprime
  vraiment : aucune autre ne la référence, et budgets et bilans se relisent dans celles qui restent.
- **Repas et lignes de repas.** `Meal` porte l'estimation totale et les métadonnées
  (moment, tag de contexte, note, photos) ; `MealItem` porte le détail aliment /
  quantité / kcal issu de l'assistant, corrigé par l'utilisateur avant enregistrement
  (FR-15, FR-16). Un `MealItem` peut référencer un `ReferenceFood` (FR-25). `Meal.photo_paths`
  liste les photos (JSON), `estimated_photo_paths` celles que l'assistant a déjà analysées, et `MealItem.photo_path` garde celle où l'aliment a été reconnu, vide
  pour un aliment saisi ou antérieur (FR-19). *Écarté* : une table `meal_photos` (une photo n'a
  pas d'autre donnée que son chemin, que le champ de fichier de Filament gère directement).
- **Table de référence par utilisateur** (`reference_foods`). Amorcée à la création du
  compte depuis `calories_reference.md`. Un aliment estimé avec une quantité précise et
  absent de la table y est ajouté à l'enregistrement du repas, sans confirmation
  (FR-23) ; une entrée existante recevant une estimation nettement différente est
  **ajustée**, jamais dupliquée (FR-24).
- **Bilan** (`reviews`, un par jour au plus). Fige la période, les pentes réelle et visée,
  la maintenance observée, la décision et la conclusion. La date du bilan suivant
  « active » vit sur `tracking_settings`, avec l'intervalle (FR-42) et la maintenance
  retenue par l'utilisateur (FR-40).
- **Journal de suivi** (`journal_entries`). Entrées datées, plus récente en premier ;
  chacune fige la régularité de saisie des 7 jours finissant à sa date
  (`weigh_in_count_7d`, `meal_count_7d`, FR-48). Une entrée peut être rattachée au bilan
  qui l'a produite (FR-41).
- **Documents « vivants ».** `HabitAnalysis` (une par utilisateur) et `WeeklyMenu` +
  `MenuItem` sont des contenus éditables, distincts du journal réel (FR-49, FR-52).
- **Mensurations** (`body_measurements`). Une table pour le tour de taille et la masse
  grasse, distingués par `kind` (`TypeMesure` : unité, bornes). La masse grasse relevée
  avec une pesée reste sur `weigh_ins` ; l'export réunit les deux sources. *Écartés* :
  rattacher `bodyfat.csv` aux pesées (une pesée exige un poids, et les notes des deux
  fichiers se remplaceraient) ; une table par mesure (mêmes colonnes, mêmes écrans).
- **Import et export** (`import_batches` + `import_rejections`). Chaque import trace son
  bilan (lignes lues / importées / déjà présentes / rejetées) et les lignes rejetées avec
  leur motif (FR-57). Le type de fichier est reconnu aux en-têtes ; une colonne inconnue
  fait refuser le fichier plutôt que d'être perdue en silence.
  - *Déclenchement* : l'import part au dépôt du fichier, la zone étant neutralisée jusqu'au
    rapport. *Écarté* : un bouton « Importer » après le dépôt (la zone annonçait déjà un
    traitement terminé). Limite assumée : un import ne s'annule pas ; « Annuler cet import »
    reste une évolution possible.
  - *Doublons* (FR-58) : **clé naturelle** formée des seules colonnes du format, comparée
    aux données présentes en **comptant les occurrences** — deux cafés identiques le même
    jour restent deux saisies, y compris après un réimport.
  - *Heure des repas* : absente du format, déduite du moment (« collation 17h00 », sinon
    heure usuelle).
  - *Export* (FR-63) : mêmes colonnes, partagées avec l'import par `TypeHistorique` ; l'import
    compare ses lignes à celles que l'export écrirait.
  - *Écartés* : l'import/export intégré de Filament (file d'attente, tables et fichiers
    propres, pour quelques centaines de lignes) ; ajouter des colonnes au format (heure,
    contexte), qui ne serait plus celui de `pdp`.
- **Périodes de suspension** (`suspension_periods`). Consultées par les calculs de pente
  et l'alarme de régularité pour exclure les intervalles concernés (FR-43, FR-60,
  FR-61).

## 4. Calculs dérivés — jamais stockés

Volume de données faible (au plus quelques pesées et repas par jour et par utilisateur) :
tous les agrégats sont calculés à la volée par des services dédiés, sans colonne ni vue
matérialisée.

| Calcul | Service | Entrées |
|---|---|---|
| Moyenne mobile 7 j du poids, pente kg/semaine (FR-13, FR-14) | `WeightTrend` | pesées, périodes de suspension |
| IMC + zone de corpulence (FR-29) | `Bmi` | poids courant, taille |
| Rapport tour de taille / taille (FR-65) | `Mensurations`, `CourbeTourDeTaille`, `ZoneTourDeTaille` | mensurations, taille |
| Masse grasse et ses zones (FR-66) | `Mensurations`, `CourbeMasseGrasse`, `ZoneMasseGrasse` | mensurations, pesées, sexe, âge |
| Budget calorique initial : Mifflin-St Jeor × facteur d'activité − déficit (FR-6, FR-7) | `CalorieBudget` | profil, rythme visé |
| Budget restant du jour (FR-17), budget hebdomadaire (FR-31) | `DailyBalance` | objectif courant, repas de la période |
| Nutriments du jour et moyenne des jours complets (FR-68, FR-85) | `NutrientIntake`, `NutrientEstimator` | repas, suspensions, tables d'aliments |
| Position d'une moyenne entre valeur visée et limite (FR-67, FR-68) | `NiveauObjectif` | objectif de l'utilisateur |
| Régularité de saisie, détection de baisse (FR-51) | `LoggingRegularity` | pesées, repas, suspensions |
| Pente réelle et visée, ajustement, maintenance observée (FR-38 à FR-40) | `PeriodicReview` | objectif, pesées, repas, suspensions |
| Date du prochain bilan, bilan dû (FR-37, FR-43) | `ReviewSchedule` | réglages, premier objectif, suspensions |

Choix retenus au Lot 2 :

- **Déficit** = rythme visé × 7 700 kcal/kg ÷ 7. **Plancher** du budget proposé :
  1 200 kcal (femme) / 1 500 kcal (homme), signalé à l'écran. Écartés : pas de plancher
  (un rythme élevé proposerait un budget dangereux) ; plancher = métabolisme de base
  (trop variable d'un profil à l'autre pour une règle de prudence).
- **Tendance** : moyenne journalière des pesées, moyenne mobile sur les 7 derniers jours
  pesés hors suspension, pente par régression linéaire sur cette moyenne (jours pesés
  hors suspension). La pente est commune aux intervalles de suivi que séparent les
  suspensions, chacun avec son propre niveau : le poids pris en voyage ne compte pas. La
  moyenne mobile ne remonte pas au-delà d'une suspension. Écartés : une seule droite (le
  saut passe pour une perte trop lente) ; le dernier intervalle seul (souvent trop court).
- **Suspensions dans les courbes (FR-36)** : points de pesée grisés, moyenne mobile
  continue. Écartés : zone verticale grisée (demande une extension de la brique
  graphiques, réévaluable) ; courbe coupée pendant la suspension (rupture trompeuse).
- **Zones de masse grasse (FR-66)** : seuils par sexe et tranche d'âge d'une seule source
  (Gallagher et al., AJCN 2000), à l'âge actuel pour toute la courbe. Écartés : cinq zones
  identiques à tout âge (trop sévères après 40 ans) ; seuils de Potter et al., JCEM 2025
  (indépendants de l'âge, incompatibles avec une zone normale qui monte) ; zones suivant
  l'âge à chaque mesure (les bandes de la brique graphiques sont horizontales).

Choix retenus au Lot 3 :

- **Budget d'un jour** : celui de l'objectif en vigueur ce jour-là ; pas de budget avant
  le premier objectif. **Semaine** du lundi au dimanche ; son budget est la somme des
  budgets de ses jours (un objectif changé en cours de semaine compte jour par jour).
  Écarté : budget du jour × 7 (faux dès que l'objectif change dans la semaine).
- **Ajustement de la table de référence (FR-24)** : seuil de ± 15 % ; au-delà, la valeur
  devient la moyenne de l'ancienne et de la nouvelle. Écartés : remplacement par la
  dernière estimation (une estimation aberrante écraserait une valeur éprouvée) ;
  moyenne pondérée par le nombre d'observations (demande un compteur par entrée, sans
  bénéfice démontré à ce volume). Libellés comparés sans casse ni espaces superflus,
  par une colonne `normalized_label` tenue à jour par le modèle, unique par
  utilisateur. Écarté : comparer `lower(label)` en SQL (sous SQLite, `lower()` ignore
  les lettres accentuées : « Épinards » et « épinards » passeraient pour deux aliments).
  Une mesure ne compte qu'une fois : à la correction d'un repas, seules les lignes
  ajoutées ou modifiées (comparées à leur état avant enregistrement) sont apprises.
  Écarté : réapprendre toutes les lignes à chaque enregistrement (la valeur glisse vers
  la même mesure à chaque correction). Une valeur observée au-delà de 900 kcal/100 g
  (graisses pures) ou de 9 000 kcal par portion n'est pas apprise et est signalée à
  l'utilisateur ; les mêmes bornes limitent la saisie dans la table.
- **Quantité précise (FR-23)** : quantité positive en g ou ml (valeur pour 100) ou en
  cuillère/pièce/portion (valeur unitaire). Une ligne sans quantité n'enrichit pas la table.
- **Cuillères (`cc` 5 ml, `cs` 15 ml)** : valeur par cuillère, lue dans la portion de référence si
  c'est une cuillère, sinon déduite de la valeur pour 100 g à 1 g/ml. Écarté : apprendre une valeur
  pour 100 g depuis une cuillère (densité inconnue : elle fausserait une valeur pesée).
- **Table initiale** : un aliment présent dans les deux tableaux de
  `calories_reference.md` donne une seule entrée portant les deux valeurs. Amorçage
  idempotent : une entrée déjà présente n'est ni dupliquée ni écrasée.
- **Photos** : disque `local` (privé) servi par URL temporaire signée de Laravel
  (`temporaryUrl`, disque `serve`), sans route dédiée ; le fichier est effacé quand la
  photo est remplacée ou retirée, et avec le repas ; à la suppression d'un compte, son
  dossier `repas/{id}` est effacé (la cascade SQL ne déclenche pas les évènements des repas).
- **Moment** : chaîne libre avec liste de suggestions (pas d'énumération fermée).

Choix retenus au Lot 7 (objectifs à deux niveaux) :

- **Deux colonnes facultatives de `goals`** : `calorie_target_kcal` (visées, sous le budget)
  et `protein_minimum_g` (sous la cible). Le budget existant garde son sens de plafond : sans
  ces valeurs, rien ne change. Écarté : une table générique d'objectifs souples (deux
  besoins réels seulement).
- **Aucun seuil dans le code** : couleurs, textes et moyennes se lisent dans l'objectif de
  l'utilisateur. Restent fixes des garde-fous, pas des objectifs : bornes de saisie et
  minimum conseillé sans suivi médical. Écarté : des valeurs proposées d'office.
- **Protéines jugées en moyenne** sur 7 jours terminés, à partir de 4 jours complets. Écartés :
  compter pour zéro un repas sans protéines (moyenne faussement basse) ; alerter sur
  plusieurs jours bas de suite (un troisième seuil à régler).
- **Protéines des aliments (FR-70)** : colonnes `protein_per_100` et `protein_per_unit`, `null`
  si inconnues, apprises à part des calories (corriger l'une ne fait pas recompter l'autre).
  Le modèle les estime pour tous les aliments, la table prime. Écarté : signaler au modèle les
  aliments connus sans protéines (liste plus longue pour un gain nul).
- **Table officielle (FR-71)** : `App\Services\Ciqual` lit `database/data/ciqual_2025.csv`,
  extrait de la [table Ciqual 2025](https://doi.org/10.5281/zenodo.17550133) de l'Anses (CC BY 4.0 ;
  calories, protéines et, s'ils sont connus, glucides, lipides et fibres (FR-80), 3 300 aliments ;
  une teneur « < 0,5 » compte pour zéro, un seuil plus élevé pour inconnue). Ordre des valeurs : table de l'utilisateur, Ciqual,
  modèle. Les calories et protéines estimées par le modèle doivent confirmer la correspondance
  (écart de 20 % au plus) ; si plusieurs aliments conviennent avec des protéines différentes, aucun
  n'est retenu. Nouvelle édition : télécharger les XML `alim` et `compo`, puis
  `php artisan miam:extraire-ciqual <dossier>`. Écartés : une table en base (données fixes, versionnées avec le code) ;
  copier Ciqual dans chaque compte (3 300 lignes par personne) ; envoyer la liste au modèle (coût).
- **Scan d'un produit (FR-87 à FR-89)** : `laraskel-scan` lit le code et n'en connaît pas le sens.
  `CodeProduit` en tire un numéro de produit (GTIN, chiffre de contrôle vérifié) sous une forme unique,
  `food_barcodes` le relie à un aliment, unique par utilisateur. `ScanAliment` enchaîne les fenêtres
  pour les deux pages. Code inconnu : `OpenFoodFacts` interroge l'API publique depuis le serveur, qui
  n'envoie que le numéro et un nom d'application (`config/miam.php`, clé `produits`). Une valeur
  absente ou impossible reste vide. Les données sont sous licence ODbL : l'origine est affichée.
  Écartés : une colonne `code` sur `reference_foods` (un aliment a plusieurs emballages) ; une copie
  locale d'Open Food Facts (plusieurs Go) ; l'appel depuis le navigateur (adresse de l'utilisateur
  transmise) ; l'enregistrement sans vérification (valeurs saisies par des bénévoles).
- **Liste des deux tables (FR-79)** : `ListeAliments` réunit en mémoire la table de l'utilisateur
  et Ciqual, puis cherche, trie et pagine ; le tableau Filament l'affiche par `records()`. Un aliment
  officiel y est un `ReferenceFood` non enregistré, d'identifiant négatif. Écarté : garder une requête
  SQL pour la seule table de l'utilisateur (deux recherches et deux tris à tenir identiques).
- **Nutriments (FR-81)** : l'énumération `Nutriment` relie chaque nutriment à ses colonnes, à la table
  officielle et à son énergie. Six colonnes de `reference_foods` (glucides, lipides, fibres, pour 100 g et
  par portion), `null` si inconnues. Écartées : une table `food_nutrients` (une ligne par valeur,
  jointures partout, pour une liste de nutriments qui ne change pas) ; un champ JSON (ni tri ni
  contrôle par la base).
- **Valeurs manquantes (FR-82)** : `CompletionNutriments` reprend la table officielle sur une
  correspondance sûre (migration, nouveau compte, `php artisan miam:completer-nutriments`).
  Pour le reste, `PropositionNutriments` interroge l'assistant par lots de 15, les aliments les plus
  mangés d'abord, et écarte les valeurs incompatibles avec les calories. Rien n'est enregistré sans
  accord. Écartés : remplir d'après un nom approchant (une valeur fausse passerait pour sûre) ;
  enregistrer directement les réponses de l'assistant.
- **Nutriments d'un repas (FR-83)** : `meal_items` porte `carb_g`, `fat_g` et `fiber_g` ; les totaux du
  repas sont calculés par `NutrimentsDuRepas`, qui nomme les aliments sans valeur. Le formulaire les
  traite comme les protéines, à une différence près : n'étant pas saisis, ils sont toujours recalculés
  quand l'aliment est renommé. `NutrientEstimator` et l'apprentissage traitent chaque nutriment à
  part. Les valeurs de l'assistant sont écartées si elles contredisent les calories
  (`CoherenceNutriments`). Écartés : des colonnes de total sur `meals` (à tenir à jour, et fausses dès
  qu'un aliment est inconnu) ; trois champs de saisie de plus par aliment (formulaire trop long).
- **Historique des nutriments (FR-84)** : mesuré le 2027-01-02 sur 538 repas réels (123 jours), dont
  15 détaillés. Sans valeur supposée pour les aliments non reconnus, un tiers des repas sont
  estimables, et 2 ou 3 jours complets ; avec elle, deux tiers, et 24 ou 25 jours. L'énergie des nutriments
  estimés retombe à 20 % près sur les calories notées dans 94 % des cas (contrôle indirect). Valeur
  supposée retenue pour les glucides (47 % de l'énergie) et les lipides (34 %), d'après
  [INCA 3](https://vie-publique.fr/files/rapport/pdf/174000565.pdf) (Anses, 2017, § 5.2). Écartée
  pour les fibres : la moyenne passait de 14 à 31 g par jour selon l'hypothèse, signe qu'elle
  refléterait la supposition plus que les repas.
- **Protéines estimées (FR-72)** : `NutrientEstimator` lit les lignes du repas, sinon sa description
  (« riz blanc (~150g), poire (1) »), et cherche chaque aliment dans la table de l'utilisateur
  puis dans Ciqual. Les calories notées servent de garde-fou : estimation réduite si les aliments
  reconnus les dépassent, refusée s'ils en couvrent moins de la moitié ; le reste compte pour
  0,04 g/kcal. Contrôle sur 398 repas aux protéines notées : 354 estimés, erreur médiane de 1 g
  (optimiste : beaucoup de ces notes viennent de la même table). Écartés : enregistrer
  l'estimation (figée, elle ne suivrait pas les corrections de la table et passerait pour une
  saisie) ; l'assistant (coût, délai, réponse variable) ; tout estimer d'après les seules calories.
- **Protéines proposées à la saisie** : même recherche, source affichée. Les calories exigent le nom
  exact : une approximation fausserait le budget. Une proposition approchante n'est pas apprise ;
  elle se reconnaît à sa valeur, recalculée à l'enregistrement. Écarté : une colonne « estimé »
  sur les lignes (un schéma de plus pour ce seul usage).
- **Conseil** : l'assistant remplit directement le formulaire, et la page garde les valeurs
  précédentes pour y revenir. Écarté après usage : afficher ses valeurs à part, à reprendre par un
  bouton (une étape de plus, peu visible).

Choix retenus au Lot 5 :

- **Période d'un bilan** : depuis le bilan précédent (à défaut, un intervalle), jamais
  moins de 21 jours. Pas de pente sans 21 jours hors suspension ni 5 jours pesés, étalés sur
  la moitié de la période ; ni si le bilan précédent date de moins de 21 jours, ou de moins
  d'un intervalle s'il est plus court. La pente des 42 derniers jours est alors affichée à titre
  indicatif, sans être enregistrée avec le bilan.
- **Écart « significatif et persistant » (FR-39)** : au moins 0,15 kg/semaine sur la
  période, et encore du même côté sur sa seconde moitié. Écarté : comparer deux bilans
  successifs (retarderait tout ajustement de trois semaines).
- **Ajustement** : écart × 7 700 ÷ 7, arrondi à 50 kcal, **150 kcal au plus** par bilan et
  jamais sous le plancher. Pas de baisse proposée si la consommation moyenne dépasse déjà
  le budget de plus de 100 kcal : c'est alors le respect du budget qui est en cause.
- **Maintenance observée (FR-40)** : consommation moyenne − pente × 7 700 ÷ 7, si au moins
  70 % des jours ont des repas. Calculée sur les 42 derniers jours, dont 35 hors suspension,
  et non sur la période du bilan : sur deux semaines, une variation d'eau la fausse de
  plusieurs centaines de kcal. Écarté : 90 jours (suit trop lentement un changement). Retenue sur choix de l'utilisateur, elle remplace
  l'estimation théorique dans les budgets proposés ; il peut y revenir. Écarté :
  l'adopter d'office (des repas oubliés la fausseraient).
- **Date de bilan et suspension (FR-43, FR-60)** : une date tombant pendant une
  suspension, ou dans les 7 jours qui suivent, est repoussée au-delà ; aucun rappel
  pendant ce temps. Calculé à la lecture par `ReviewSchedule`. Écarté : réécrire la date
  enregistrée (elle ne suivrait plus une suspension corrigée).
- **Rappel (FR-37)** : encart en tête du tableau de bord, où mène la connexion, et badge
  du menu. Écarté : fenêtre bloquante.
- **Baisse de régularité (FR-51)** : 7 derniers jours révolus hors suspension, sous la
  moitié de la moyenne des 28 jours suivis d'avant ; rien avant deux semaines de suivi.

Le **facteur d'activité** (PRD §9, à définir) est une échelle fermée de niveaux
(p. ex. sédentaire 1,2 · léger 1,375 · modéré 1,55 · soutenu 1,725 · intense 1,9),
portée par une énumération `ActivityLevel` ; le profil stocke le niveau, pas le facteur.

## 5. Frontière avec l'assistant (LLM)

Toute interaction avec un modèle passe par la brique **`laraskel-llm`** (Prism) : appels
multi-provider, prompts internes, journalisation, coûts. Miam **ne parle jamais
directement à un fournisseur**.

Miam apporte :

1. **Un constructeur de contexte** (`AssistantContext`) : un contexte **par demande**,
   réduit à ce qu'elle exige (FR-45, tableau ci-dessous).
2. **Le prompt système « diététicien / nutritionniste »** (repris des consignes de
   `pdp`) : analyses fondées sur des données établies, aveu d'incertitude plutôt
   qu'extrapolation (FR-44).
3. **Des cas d'usage typés** :
   - *estimer un repas* (texte ou photos) → réponse **structurée**
     `{ aliments: [{ libellé, quantité, unité, kcal_reference }] }` que Miam mappe en
     `MealItem` ; l'utilisateur corrige avant enregistrement (FR-15, FR-16) ;
   - *discuter d'un repas* → réponse et liste de modifications `{ action, ligne, … }` (FR-74) ;
   - *proposer un menu de semaine* (FR-54) ;
   - *dialogue de coaching* texte + image (FR-46).

**Le modèle comprend et rédige, Miam calcule.** Le contexte porte des résultats, pas des
données brutes à dépouiller ; valeurs absentes et rubriques vides sont omises.

| Demande | Données transmises | Calculé par Miam |
|---|---|---|
| Estimation | description, photos pas encore analysées, noms des aliments déjà dans le repas ; **noms** des aliments connus (texte : ceux qui partagent un mot avec la description ; photo : tous, bornés) | calories et protéines des lignes et total |
| Discussion sur un repas | lignes, description et photos du repas, derniers échanges, noms des aliments connus proches | application des modifications, calories, protéines et total |
| Coaching | profil, objectifs, derniers repas et pesées, habitudes, suspensions récentes, 5 dernières entrées du journal, derniers échanges | tendance du poids (`WeightTrend`), dernière mensuration de chaque type et son écart sur 90 jours, budgets restants et totaux par jour (`DailyBalance`), impact des contextes (`ContextImpact`) |
| Conseil sur les objectifs | profil, objectif en vigueur, poids, mensurations, calories, protéines, poids cible et rythme saisis | budget calculé (`CalorieBudget`), minimum conseillé, cohérence des valeurs reçues |
| Menu | profil, objectif en vigueur, aliments fréquents, habitudes, saison, consignes | total de chaque jour comparé au budget (± 10 %) ou, si elles sont fixées, compris entre les calories visées (− 10 %) et le budget ; repas libre |

Mise en œuvre (`app/Assistant`) : `AssistantContext` (volumes dans `config/miam.php`),
prompts Blade versionnés `resources/views/prompts/` (`dieteticien`, `estimation-repas`),
`EstimationRepas` (schéma de sortie, traduction en lignes de repas). L'estimation est
une action du formulaire **Nouveau repas** du Lot 3 : elle remplit les aliments et le
total, que l'utilisateur corrige ; l'enregistrement reste celui du Lot 3 (total
recalculé, apprentissage de la table). Un aliment connu prend la valeur de la table
(FR-25) ; pour un autre, le modèle estime une valeur pour 100 g / 100 ml, ou par pièce ou
portion, que Miam multiplie par la quantité et réapplique si l'utilisateur la corrige.
Si le calcul est impossible (unité que la table ne connaît pas, quantité absente), les
calories restent à saisir, avec un avertissement. Sans modèle branché (fournisseur « simulation » de la brique),
l'estimation est refusée comme en mode dégradé plutôt que de proposer des aliments
fictifs.

**Estimations cumulées** (FR-16) : le formulaire retient les photos et la description déjà
estimées et n'envoie que ce qui est nouveau, en un seul appel ; les lignes reçues s'ajoutent aux
autres. Le modèle numérote la photo de chaque aliment, ce qui permet de retirer les aliments
d'une photo supprimée. *Écartés* : un appel par photo (plus long, et un plat visible sur deux
photos serait compté deux fois) ; réestimer toutes les photos à chaque ajout (perdrait les
corrections de l'utilisateur).

La **discussion sur un repas** (`CorrectionRepas`, FR-74) se tient dans le formulaire. Le modèle
désigne des lignes par leur numéro, Miam applique : une ligne non citée ne peut pas changer, et
la liste des changements affichée est calculée, pas rédigée par le modèle. Un même aliment garde
ses valeurs de référence, sauf si le modèle signale que l'utilisateur les a données ou contestées.
Les messages sont une propriété Livewire verrouillée, comme ceux du coaching.

**Poids des photos** : le navigateur réduit les photos choisies ou prises (2 000 px) ; le champ
applique la limite de la brique. Une photo trop lourde (antérieure, ou glissée) fait refuser
l'estimation en la nommant ; la discussion s'en passe et le dit. *Écartés* : faire
rendre au modèle le repas entier (il pourrait altérer ou oublier des lignes) ; passer par la page
**Assistant** (elle ne connaît pas un repas en cours de saisie).

Le **dialogue de coaching** (`Coaching`, page **Assistant**) envoie à chaque question
la synthèse du suivi dans les consignes système et les derniers échanges dans le
message (la brique n'envoie qu'un message par appel ; `miam.assistant.echanges` les
borne). Chaque échange réussi est gardé (FR-86 ; `Conversation`, `ConversationMessage`), photo
exceptée ; la page `Conversations` les liste, renomme et supprime. Ce sont des données de santé :
suppression réelle, en cascade depuis le compte et la conversation, et `Coaching` vide l'extrait de
réponse du journal technique de la brique, que l'administrateur peut lire. Coûts et jetons y
restent. Les conversations passées n'alimentent pas le contexte des nouvelles : les décisions à
garder vont au journal de suivi (FR-47). Sans modèle branché, les
cas d'usage refusent la demande (`ModeleBranche`).

**Photos privées** (FR-5) : le navigateur peut substituer un chemin texte à l'état d'un
champ de fichier. Les champs photo activent `preventFilePathTampering()` de Filament,
limité au dossier de l'utilisateur (`PhotoPrivee`) ; le même contrôle précède tout envoi
à l'assistant, et le modèle `Meal` refuse une photo hors du dossier de son propriétaire.
Les messages affichés sont une propriété Livewire verrouillée, chaque message repris
est tronqué (`miam.assistant.longueur_message` ; le dernier garde son début et sa fin,
`longueur_dernier_message`), et les appels sont limités par
utilisateur dans la brique (`LARASKEL_LLM_LIMITE_MINUTE` / `_JOUR`).

**Réglages à l'écran** : la brique `laraskel-settings` ajoute la page Configuration au panel
d'administration. `config/parametres.yaml` y déclare les volumes `miam.assistant.*`, dans l'onglet
de la brique LLM ; les défauts restent dans `config/miam.php` et `config/laraskel-llm.php`.

Les **menus** (`WeeklyMenuResource`) : un menu par semaine, repéré par son lundi ; ses
repas (jour 1 à 7, moment, description, calories indicatives, repas libre unique et
sans calories) se gèrent dans la page du menu. `PropositionMenu` demande au modèle une
sortie structurée (contexte du menu, saison, consignes ; plafond de jetons relevé par
`jetonsMax()`, une semaine dépassant le défaut de la brique) et **remplace** les repas du
menu, sauf si elle laisse un jour sans repas : elle est alors refusée. Un jour hors budget ou un repas
libre manquant est signalé sans refus : corriger un repas est plus rapide que relancer la
proposition. Le délai d'attente
(`LARASKEL_LLM_DELAI`, 120 s conseillées) doit suivre ce plafond. La reprise d'un repas du menu (FR-55) ouvre « Nouveau repas » pré-rempli
(moment, description, calories) : le journal reste alimenté par le seul formulaire de
repas, le menu n'est pas modifié.

*Écartés* : une page « Nouveau repas assisté » distincte (dupliquerait le formulaire,
le budget et l'apprentissage du Lot 3) ; laisser au seul modèle l'usage de la table de
référence (rien ne garantit qu'il la respecte) ; transmettre la table entière avec ses
valeurs (les deux tiers du contexte, pour des aliments rarement mangés) ; ne demander au
modèle que l'identification (les aliments inconnus, majoritaires, resteraient sans
calories) ; analyser sans modèle une description en texte libre (fragile, gain faible) ; faire évoluer la
brique pour un dialogue multi-messages natif (le gabarit suffit à ce volume) ; créer le
repas réel directement depuis le menu, sans formulaire (pas d'ajustement possible, et
la logique d'enregistrement du Lot 3 serait dupliquée) ; ajouter la proposition de
l'assistant aux repas existants plutôt que les remplacer (doublons de jours).

**Mode dégradé.** Si le pont est indisponible, Miam l'affiche explicitement et laisse
l'utilisateur saisir manuellement les calories d'un repas (jamais d'échec silencieux,
`.ai/rules/app.md`). L'estimation par photo n'est pas rejouée en différé (§1).

## 6. Architecture d'interface et séparation des responsabilités

![Composants](diagrams/miam-composants.png)

*Conventions des diagrammes : [PlantUML](https://github.com/flub78/laraskel/blob/main/packages/dev/doc/conventions-plantuml.md#composants).*

**Retenu.** Miam est une **application Filament** : un panel d'administration (fourni par
la brique utilisateurs/rôles) et un **panel utilisateur** pour le suivi. Les écrans
courants (objectifs, pesées, repas, table de référence, bilans, menus, journal) sont des
*resources* Filament, le profil (une ligne par utilisateur) une page d'édition ; le parcours de saisie d'un repas depuis le smartphone
(CU-1 : photo → estimation → ajustement en une opération) et le bilan périodique (CU-3)
sont des **pages Filament dédiées**. Les visualisations sont des **widgets graphiques**
(brique visualisation).

Raisons : Filament v5 est déjà le socle d'IHM de Laraskel (panels, tables, formulaires,
widgets de graphiques), il est responsive, et la charte impose « Livewire uniquement via
Filament ». Un seul système d'IHM à maintenir.

Responsabilités :

- **Miam** : le domaine (entités du §3), les calculs (§4), la construction du contexte
  et des prompts de l'assistant (§5), l'import, les écrans et parcours.
- **Briques Laraskel** : authentification, rôles, audit, rendu des graphiques, appels
  LLM.
- **Hors application** : le fournisseur LLM (via le pont), le disque privé des photos.

### Alternatives écartées

| Option | Raison de l'écart |
|---|---|
| App utilisateur en Blade + Livewire sur mesure (hors Filament) | Contraire à la charte Laraskel (« Livewire uniquement via Filament ») ; deux systèmes d'IHM à maintenir. Réévaluable si le parcours mobile s'avère trop contraint dans Filament — ce serait alors un écart documenté. |
| App utilisateur en Blade + Alpine.js + Chart.js, sans Livewire | Respecte la charte mais réécrit tables, formulaires et widgets que Filament fournit déjà ; coût sans bénéfice à ce stade. |
| SPA (Inertia + Vue) | Stack absente de Laraskel (PRD §2.3) ; introduit un front à part entière. |

### 6.1 Habillage : une charte, un fichier

Toutes les pages reprennent le look de la page d'accueil (couleurs, polices, cartes
arrondies, logo). Les valeurs vivent dans **`resources/css/charte.css`** (variables CSS
`--miam-*`, nommées par rôle : principale, accent, fond…), le seul fichier à modifier ; trois feuilles l'importent et les appliquent à
leur surface, sans valeur propre :

| Surface | Feuille | Branchement |
|---|---|---|
| Page d'accueil | `resources/css/app.css` | jetons Tailwind (`@theme inline`) tirés de la charte |
| Panels Filament `/app` et `/admin` | `resources/css/filament/theme.css` | thème Filament commun : `viteTheme()` pour `/app`, `laraskel-panel.administration.vite_theme` pour `/admin` |
| Connexion, mot de passe, profil (laraskel-users) | `resources/css/laraskel-users.css` | `laraskel-users.stylesheets` : chargée après la feuille intégrée, redéfinit ses variables `--lu-*` |
| Icônes d'onglet et d'écran d'accueil des téléphones | `resources/views/partials/icones.blade.php`, `public/manifest.json` | images opaques tirées de `images/logo-miam.svg` ; celles de `charte-graphique/icons` ont un logo minuscule |

Le logo est un fichier unique, `public/images/logo-miam.svg`, affiché avec le nom de
l'application partout (`laraskel-panel.marque.avec_nom`). Les polices sont déclarées dans
`vite.config.js` et chargées par `@fonts` (accueil, écrans laraskel-users) et par un
*render hook* Filament (panels). Le mode sombre des panels garde le rendu Filament, avec
la couleur principale de la charte.

**Quatre teintes**, numérotées pour changer de palette sans les renommer, portent l'information : chiffres
clés, groupes du menu, moments de repas (`FamilleMoment`, qui classe aussi les moments
libres). Chacune existe en dégradé (texte blanc, contraste d'au moins 4,5, testé), en
teinte vive et en teinte pâle. Chart.js ne lisant pas les variables CSS, `App\Filament\App\Charte`
reprend les teintes vives ; un test garantit l'égalité avec `charte.css`. L'IMC et les
calories par jour gardent la palette de `laraskel-charts`, lisible par les daltoniens : la
couleur y a un sens (zone, écart au budget).

*Écartés* : publier et restyler les vues de laraskel-users (copie à maintenir à chaque
évolution de la brique) ; reprendre les couleurs dans `->colors()` des panels (seconde
source de vérité, en PHP) ; une feuille par panel (deux thèmes à tenir identiques).

## 7. Confidentialité et cycle de vie des données

- **Photos de repas** : stockées sur un **disque privé** (hors `public/`), jamais servies
  en direct — accès par URL signée à durée limitée. Pas de `spatie/medialibrary` (PRD
  §5.2 exclut la médiathèque) : des chemins de fichiers sur `Meal` suffisent ; la suppression
  d'une photo n'efface pas le repas (FR-19).
- **Effacement total** (PRD §9) : une action utilisateur supprime l'ensemble de ses
  données de suivi et ses photos. Les FK `created_by` / `updated_by` étant `nullOnDelete`,
  la suppression d'un compte par l'administrateur ne casse pas l'intégrité ; l'effacement
  des données de suivi est une opération distincte, déclenchée par l'utilisateur.
- **Open Food Facts** : reçoit le numéro du produit scanné, rien sur l'utilisateur. Les images de
  l'appareil photo ne quittent pas le téléphone.
- **Isolation** : cf. §3 (global scope / policies). Aucune vue inter-utilisateurs, y
  compris pour l'administrateur (FR-5).

## 8. Dépendances et ordonnancement

L'ordre des lots (détaillé dans [`doc/plans/suivi-poids-calories.md`](../plans/suivi-poids-calories.md),
avec les prérequis Laraskel de chaque lot) découle des dépendances entre briques :

1. **Brique utilisateurs/rôles** (Laraskel) extraite et consommée → comptes, profil.
2. **Objectifs + pesées + courbe de poids** — ne dépend que de `laraskel-core` et de la
   brique visualisation.
3. **Journal alimentaire + table de référence** — saisie manuelle d'abord.
4. **Pont LLM** extrait et consommé → estimation texte/photo, assistant de coaching,
   proposition de menus.
5. **Bilan périodique, vues de contexte, import** — s'appuient sur les données
   accumulées aux lots précédents.
6. **Glucides, lipides et fibres** (lots 8 à 10) — table de référence, puis repas, puis
   tableau de bord : chaque étape lit les valeurs de la précédente.
