---
name: pr-review
description: Relit une pull request GitHub et poste une synthèse unique en commentaire.
argument-hint: "<numéro de PR>"
disable-model-invocation: true
---

# Relire une pull request

Numéro de PR : $ARGUMENTS

## Étapes

1. Lire la PR avec `gh pr view $ARGUMENTS` et son diff avec `gh pr diff $ARGUMENTS`.
2. Analyser les fichiers modifiés avec les critères de `/code-review` : bugs avérés ou possibles, inefficacité, code mort, style, complexité, duplication.
3. Regrouper un problème répété en une seule remarque qui liste toutes ses occurrences (`fichier:ligne`).
4. Classer les problèmes par criticité décroissante dans une synthèse.
5. Poster la synthèse en un seul commentaire : `gh pr comment $ARGUMENTS --body-file <fichier>`. Pas de commentaires ligne par ligne.
6. Ne pas poser d'état formel (`approve`, `request changes`) : l'utilisateur décide seul de l'approbation et du merge.
7. Résumer la revue dans la conversation.
