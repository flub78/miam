# Revue — PR #11 : section « Démarrer » placée en tête du README

- **Branche** : `docs/readme-demarrage` (commit `3484964`)
- **Date** : 2026-12-27
- **Périmètre** : `README.md`, seul fichier modifié. Les affirmations du README ont été
  comparées au code, aux routes et à `composer.lock`.

## Verdict

La PR déplace la section sans en changer le texte, comme annoncé. Aucun risque pour
l'application, aucun défaut bloquant. Le déplacement met toutefois en tête de page une commande
qui échoue sur un poste neuf (point 1) et une description inexacte de `/admin` (point 2). La
relecture a aussi relevé une version de PHP fausse, antérieure à la PR (point 3).

## Problèmes relevés

### 1. La première commande du README échoue sur un poste neuf — moyen (introduit)

« Démarrer » précède désormais « Prérequis » et « Installation ». Une personne qui suit la page
dans l'ordre lance `composer dev` sans dépendances, sans `.env` ni base. Le nouvel ordre convient
à qui a déjà installé le projet, mais rien ne le dit.

Correction proposée : garder la section en tête, avec une phrase d'introduction (« Projet déjà
installé ; sinon, commencer par [Prérequis](#prérequis) »).

### 2. `/admin` ne contient pas la table de référence — faible (préexistant, mis en avant)

Les routes de `/admin` couvrent les comptes, le journal des échanges avec l'assistant et les
démonstrations des briques. La table de référence est propre à chaque utilisateur et se trouve
dans `/app` (« Alimentation → Table de référence »).

Correction proposée : « le panel d'administration (comptes, journal des échanges avec
l'assistant), réservé aux administrateurs ».

### 3. Version minimale de PHP inexacte — moyen (préexistant)

Le README annonce PHP ≥ 8.3, mais les versions verrouillées de Symfony exigent PHP ≥ 8.4.1 :
`composer setup` échoue en 8.3. La CI ne teste que 8.4 et 8.5. `composer.json` porte la même
borne (`^8.3`).

Correction proposée : « PHP ≥ 8.4.1 » dans le README. Aligner `composer.json` est un changement
distinct, qui touche aussi `composer.lock`.

### 4. Extensions PHP non citées — faible (préexistant)

`intl` et `zip` sont exigées par des dépendances de Filament et ne font pas partie des
extensions demandées par Laravel. Leur absence arrête l'installation.

### 5. Mise en forme — faible (introduit)

- Ligne 20 : deux espaces seuls sur la ligne (signalés par `git diff --check`).
- Ligne 9 : pas de ligne vide entre le titre « Lancer le projet en local » et « Démarrer »,
  contrairement au reste du fichier.

## Points vérifiés sans anomalie

- `composer dev`, `composer setup`, `composer test` et `composer qa` existent et font ce qui est
  décrit.
- L'adresse `http://localhost:8000` correspond à `APP_URL` dans `.env.example`.
- La section n'est plus présente à son ancien emplacement : pas de doublon, pas de lien cassé.
- La PR se fusionne sans conflit avec `main` et avec la PR #12. CI verte.

## Suivi des corrections (par criticité décroissante)

- [x] 1. Indiquer que « Démarrer » suppose le projet installé, avec un lien vers les prérequis
- [x] 3. Corriger la version minimale de PHP dans le README. Reste à décider : aligner la borne
  `^8.3` de `composer.json`
- [x] 2. Corriger la description de `/admin`
- [x] 4. Citer les extensions `intl` et `zip`
- [x] 5. Retirer les espaces en fin de ligne et ajouter la ligne vide manquante
