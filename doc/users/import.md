# Importer et exporter son historique

Menu **Mon profil → Import et export**. Vous n'agissez que sur vos propres données.

## Importer un fichier

1. Préparez un fichier CSV dont la première ligne est exactement :
   - pesées (`weight.csv`) : `date,weight_kg,notes`
   - repas (`food.csv`) : `date,meal,description,calories_est,protein_g,notes`
   - tours de taille (`waist.csv`) : `date,waist_cm,notes`
   - masses grasses (`bodyfat.csv`) : `date,bodyfat_pct,notes`
2. Déposez-le (2 Mo et 10 000 lignes au plus) : l'import démarre aussitôt. Miam reconnaît le
   type à la première ligne ; importez un fichier à la fois.
   Un import ne s'annule pas : vérifiez le fichier avant de le déposer.
3. Lisez le rapport : lignes importées, déjà présentes, rejetées.

Exemple de repas :

```csv
date,meal,description,calories_est,protein_g,notes
2026-08-31,déjeuner,"poulet, riz",650,42.5,
```

À savoir :

- les dates s'écrivent `AAAA-MM-JJ` ; un texte contenant une virgule se met entre
  guillemets. Un fichier de tableur séparé par des points-virgules est accepté ;
- `description`, `protein_g` et `notes` peuvent rester vides ;
- le fichier ne donne pas l'heure des repas : Miam prend l'heure usuelle du moment
  (déjeuner à 12 h 30…) ou celle écrite dans le moment (« collation 17h00 ») ;
- Miam garde une décimale pour les poids, les protéines et les mensurations, aucune pour
  les calories. Le rapport signale les valeurs arrondies ;
- une masse grasse déjà saisie avec une pesée, à la même date et avec la même valeur, compte
  comme déjà présente ; la note du fichier n'est alors pas reprise ;
- un fichier ne contient qu'un type de données.

## Corriger les lignes rejetées

Le rapport donne le numéro de chaque ligne rejetée et la correction à faire. Corrigez
votre fichier et importez-le à nouveau **en entier** : les lignes déjà présentes ne sont pas
ajoutées une seconde fois.

Une ligne compte comme déjà présente si toutes ses valeurs sont identiques. Si vous avez
modifié un repas dans Miam depuis l'import, réimporter le fichier d'origine ajoute donc
l'ancienne version à côté de la nouvelle.

Si le fichier entier est refusé (colonnes non reconnues, par exemple), rien n'est importé.

## Exporter ses données

Un bouton par type de données (pesées, repas, tours de taille, masses grasses) télécharge un
fichier au même format, que Miam sait réimporter. Les masses grasses saisies avec une pesée
sont dans `bodyfat.csv`.

Ce format ne contient pas tout : l'heure et le contexte des repas, le détail des aliments,
les photos et la masse musculaire n'y figurent pas. Ce n'est pas une sauvegarde
complète de votre compte.
