---
name: create-prd
description: Rédige un PRD (exigences fonctionnelles et cas d'usage) dans doc/prds.
argument-hint: "[fonctionnalité]"
disable-model-invocation: true
---

# Créer un PRD

Fonctionnalité : $ARGUMENTS

Le PRD (Product Requirement Document) décrit les fonctionnalités et les exigences d'un produit ou d'une fonctionnalité à développer, afin que tous partagent les mêmes objectifs et les mêmes attentes.

Génère un document markdown dans `doc/prds`. Il comprend une description claire du problème à résoudre, les objectifs, les fonctionnalités clés, les cas d'usage, les exigences et les critères de succès. Il ne contient aucun élément de design.
