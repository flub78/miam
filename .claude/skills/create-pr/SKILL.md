---
name: create-pr
description: Pousse la branche courante et ouvre la pull request GitHub.
argument-hint: "[titre]"
disable-model-invocation: true
---

# Créer une pull request

Pousse la branche courante et ouvre la pull request correspondante. Titre facultatif : $ARGUMENTS

Lancer cette commande vaut accord de l'utilisateur pour pousser cette branche, et elle seule.

## Étapes

1. Vérifier qu'on n'est pas sur `main`. Sinon, s'arrêter et proposer `/branch`.
2. Vérifier l'état du dépôt avec `git status`. S'il reste des modifications non commitées, demander si elles font partie de la PR avant de les committer.
3. Lister les commits absents de `origin/main` (`git log origin/main..HEAD --oneline`). S'il n'y en a aucun, le dire et s'arrêter.
4. Vérifier que `composer qa` passe sur l'état à publier. En cas d'échec, s'arrêter et présenter l'erreur.
5. Pousser la branche : `git push -u origin <branche>`.
6. Rédiger le titre (celui fourni, sinon déduit des commits) et le corps : résumé des changements, vérifications faites, liens vers les documents de `doc/prds`, `doc/design` ou `doc/plans` concernés.
7. Créer la PR avec `gh pr create`, puis donner son URL à l'utilisateur.
