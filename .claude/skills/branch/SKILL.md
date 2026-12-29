---
name: branch
description: Crée une branche de travail depuis un main à jour.
argument-hint: "<sujet de la branche>"
disable-model-invocation: true
---

# Créer une branche

Crée une branche de développement à partir de `main` pour isoler un travail. Sujet : $ARGUMENTS

## Étapes

1. Vérifier l'état du dépôt avec `git status`. S'il y a des modifications non commitées, les signaler et demander s'il faut les committer, les mettre de côté (`git stash`) ou les emporter dans la nouvelle branche.
2. `git fetch origin`, puis vérifier que `main` est à jour avec `origin/main`. Si elle est en retard, proposer de la mettre à jour avant de continuer.
3. Choisir un nom selon les préfixes déjà utilisés dans le dépôt (`git branch -a`, titres des PR récentes) ; à défaut `feat/`, `fix/`, `docs/` ou `refactor/`, suivi d'un court identifiant tiré du sujet.
4. Créer la branche et s'y placer : `git checkout -b <branche> main`.
5. Donner à l'utilisateur le nom de la branche créée.
