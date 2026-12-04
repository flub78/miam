# Revue — PR #4 : Lot 3, journal alimentaire et table de référence

- **Branche** : `feat/lot-3-journal-alimentaire` (commits `71f8c62`..`f711561`)
- **Date** : 2026-12-04
- **Périmètre** : code applicatif (`app/`), migrations, factories, tests. La documentation
  et la table `database/data/calories_reference.md` n'ont été que survolées.

## Verdict

Le lot est complet, testé (39 tests) et lisible. Deux défauts de l'apprentissage de la
table de référence sont **confirmés par un test jetable** et doivent être corrigés avant le
merge (points 1 et 2). Le reste relève de la robustesse, de l'efficacité et du style.

## Problèmes relevés

### 1. L'apprentissage est réappliqué à chaque correction du repas — élevé (confirmé)

`EditMeal::afterSave()` appelle `MealRecorder::finaliser()`, qui relance
`ReferenceFoodLearning::apprendre()` sur **toutes** les lignes, modifiées ou non. Une même
mesure est donc comptée à chaque enregistrement : la valeur de référence glisse vers elle
jusqu'à entrer dans le seuil de 15 %.

Constaté : Banane à 89 kcal/100 g, une ligne à 200 kcal/100 g, puis trois corrections de
la seule note du repas → 144,5 → 172,3 → 186,2. La règle FR-24 (moyenne de l'ancienne et
de la nouvelle valeur) devient « remplacement progressif ».

Correction proposée : n'apprendre que des lignes créées ou dont `label`, `quantity`,
`unit` ou `kcal` ont changé. Le `Repeater` enregistre les lignes avant `afterSave` : on
peut comparer `created_at`/`updated_at` des lignes à l'instant de l'enregistrement, ou
mieux, déclencher l'apprentissage depuis un évènement `saved` de `MealItem` filtré par
`wasRecentlyCreated || wasChanged([...])`. Ajouter le test de non-régression.

### 2. Aucune borne de plausibilité sur la valeur apprise — élevé (confirmé)

La valeur apprise vaut `kcal / quantité × 100`, sans contrôle. Une faute de frappe
(0,1 g pour 900 kcal) crée une entrée à **900 000 kcal/100 g**, alors que le formulaire de
la table limite la saisie à 9 000. Sous SQLite, la valeur est stockée telle quelle (le
`decimal(6,1)` n'est pas appliqué) ; sous MySQL strict, l'insertion lèverait une erreur
**après** l'enregistrement du repas, donc une page d'erreur pour une action en partie
réussie.

Correction proposée : ignorer une valeur hors bornes (par exemple au-delà de 900 kcal/100 g,
la densité des graisses pures, ou de 9 000 kcal par portion) et le signaler à
l'utilisateur par une notification (« Calories de la banane non retenues pour la table :
… ») plutôt qu'en silence.

### 3. Unicité du libellé sensible à la casse dans le formulaire de la table — moyen

L'apprentissage, l'amorçage et le calcul des calories reconnaissent un aliment par son
libellé **normalisé** (casse, espaces). Mais la règle `unique` du formulaire et l'index
`unique(user_id, label)` comparent le libellé brut : l'utilisateur peut créer « pomme »
à côté de « Pomme ». Deux entrées se normalisent alors pareil : `keyBy` dans
l'apprentissage et `first()` dans `caloriesDeReference()` en choisissent une au hasard.

Correction proposée : valider l'unicité sur la forme normalisée dans le formulaire (règle
`Closure` qui compare `ReferenceFood::normaliser()`), avec le même message d'erreur.

### 4. Contexte nommé « Sans contexte » écrasé dans la vue Contextes — moyen

`ContextImpact::parContexte()` range les repas sans tag sous la clé
`ContextImpact::SANS_CONTEXTE`. Un utilisateur qui tague ses repas « Sans contexte » voit
sa ligne remplacée par celle des repas sans tag, sans avertissement.

Correction proposée : indexer les lignes par une clé interne (`''` pour l'absence de
tag) et ne garder le libellé que dans la colonne `contexte`.

### 5. Budget recalculé trois fois par rendu du formulaire — moyen (efficacité)

L'encart de budget appelle `titreBudget()`, `detailBudget()` et `couleurBudget()`. Chacune
appelle `budget()`, qui reconstruit `DailyBalance::utilisateurCourant()` : trois lectures de
**tous** les objectifs et de **tous** les repas de l'utilisateur, à chaque rendu. Le
formulaire est `live` : chaque saisie de calories relance ces requêtes.

Correction proposée : calculer le budget une fois par rendu (mémoïsation par jour et par
total, ou `once()` comme `titreDuJour()`), et ne charger que les repas du jour concerné.

### 6. Calories de référence : toute la table chargée à chaque champ quitté — faible (efficacité)

`MealForm::caloriesDeReference()` charge les ~300 entrées de l'utilisateur et les
normalise une à une à chaque sortie de champ d'une ligne. Une requête ciblée
(`whereRaw('lower(label) = ?')`, puis comparaison normalisée sur le petit résultat) suffit.

### 7. Le total saisi est remplacé sans prévenir quand des aliments sont détaillés — faible (UX)

`MealRecorder::finaliser()` remplace `estimated_kcal` par la somme des lignes. Le formulaire
reporte déjà cette somme, mais un total modifié à la main après coup est écrasé sans
message. L'aide du champ l'annonce ; rendre le champ en lecture seule quand des lignes
existent rendrait la règle visible.

### 8. Photos orphelines à la suppression d'un compte — faible

La photo est effacée par l'évènement `deleted` du modèle `Meal`. La suppression d'un
compte supprime les repas par cascade SQL, sans évènement : les fichiers
`repas/{id}/…` restent sur le disque. Effacer le dossier `repas/{id}` à la suppression de
l'utilisateur.

### 9. Écart au rythme de la semaine calculé avec le budget du jour — faible

`BudgetHebdomadaire` multiplie le budget **d'aujourd'hui** par le nombre de jours écoulés.
Si l'objectif a changé en cours de semaine, le cumul diffère de la somme des budgets de
chaque jour, que `DailyBalance::budgetDuJour()` sait pourtant donner. Même remarque pour
`budgetHebdomadaire()` (× 7). Choix simplificateur documenté, à confirmer.

### 10. Amorçage de 293 aliments à chaque utilisateur créé dans les tests — faible (efficacité)

Le hook `created` de `User` lit le fichier Markdown et insère 293 lignes pour **chaque**
`User::factory()->create()`, y compris dans les tests qui n'en ont pas besoin. Prévoir un
état de factory sans amorçage, ou mettre en cache le résultat de `entrees()`.

### 11. Code dupliqué — style

- Formatage des nombres à la française (`number_format($v, 0, ',', ' ')`) répété dans
  `MealForm`, `MealsTable`, `BudgetHebdomadaire` et `Contextes`.
- Liste des contextes connus : même requête dans `MealForm::contextesConnus()` et le filtre
  de `MealsTable`.

Un petit utilitaire (`App\Support\Nombre::kcal()`) et une portée `Meal::contextesConnus()`
suffisent.

### 12. Nommage de paramètre incohérent — style

`AmorcerTableReference` et `ReferenceFoodResource` nomment `$requete` un paramètre de
closure. Sans effet ici, mais Filament injecte certains paramètres **par leur nom**
(`$query`, `$rule`…) : ce même nom a déjà causé deux bugs pendant le lot. Préférer les
noms attendus par Filament dans les closures qu'il appelle. Vérifié : le filtre « Type de
valeur » fonctionne (Filament le résout par son type `Builder`), mais aucun test ne le
couvre ; en ajouter un.

## Points vérifiés sans remarque

- Isolation par utilisateur : portée globale et politiques sur `Meal` et `ReferenceFood` ;
  l'apprentissage écrit dans la table du propriétaire du repas (testé).
- Photo privée, servie par URL signée temporaire, effacée au remplacement, au retrait et
  à la suppression du repas.
- Amorçage idempotent, sans écraser les corrections de l'utilisateur ; erreur explicite si
  le fichier manque ; commande avec message pour une adresse inconnue.
- Colonnes d'audit sur les trois tables ; index adaptés aux requêtes (`user_id, eaten_at`).
- Budget du jour en correction : le repas corrigé est retiré du « déjà consommé ».

## Suivi des corrections (par criticité décroissante)

Tous les points sont corrigés, un commit par point (`20255b2`..), chacun avec ses tests
(TDD pour les défauts) et `composer qa` vert. Choix notables : colonne
`normalized_label` pour l'unicité et la recherche des aliments (points 3 et 6) ; budget
de la semaine = somme des budgets de ses jours (point 9, PRD FR-31 mis à jour) ;
utilisateurs de factory sans table de référence, état `avecTableReference()` (point 10).

- [x] 1. N'apprendre que des lignes créées ou modifiées (test de non-régression : corrections répétées)
- [x] 2. Bornes de plausibilité sur la valeur apprise, avec notification si elle est écartée
- [x] 3. Unicité du libellé sur la forme normalisée dans le formulaire de la table
- [x] 4. Clé interne pour les repas sans contexte dans `ContextImpact`
- [x] 5. Un seul calcul du budget par rendu du formulaire, limité au jour concerné
- [x] 6. Requête ciblée dans `caloriesDeReference()`
- [x] 7. Total en lecture seule quand des aliments sont détaillés
- [x] 8. Effacer les photos d'un compte supprimé
- [x] 9. Budget de semaine : somme des budgets de chaque jour
- [x] 10. Factory d’utilisateur sans amorçage pour les tests (état `avecTableReference()` ; suite 5,3 s → 4,7 s)
- [x] 11. Factoriser le formatage des nombres et la liste des contextes
- [x] 12. Noms de paramètres de closures alignés sur Filament, et test du filtre « Type de valeur »
