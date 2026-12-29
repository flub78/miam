---
name: merge-pr
description: Vérifie puis merge une pull request GitHub après confirmation.
argument-hint: "<numéro de PR>"
disable-model-invocation: true
---

# Merger une pull request

Numéro de PR : $ARGUMENTS

## Étapes

1. Vérifier la CI avec `gh pr checks $ARGUMENTS`. Si elle est absente ou en échec, le dire et proposer de lancer `composer qa` sur la branche avant de continuer.
2. Vérifier l'absence de conflit avec `gh pr view $ARGUMENTS --json mergeable`. En cas de conflit, s'arrêter et expliquer comment le résoudre localement.
3. Demander une confirmation explicite : le merge est visible de tous et difficile à annuler.
4. Merger sans squash ni rebase : `gh pr merge $ARGUMENTS --merge`.
5. Mettre `main` à jour : `git checkout main && git pull`.
6. Demander s'il faut supprimer la branche. Seulement après accord : `git push origin --delete <branche>` et `git branch -d <branche>`.
7. Confirmer que la PR est mergée et que `main` est à jour.
