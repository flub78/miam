---
name: security-audit
description: Audit de sécurité des fichiers ou dossiers indiqués, avec rapport dans doc/reviews.
argument-hint: "[fichiers ou dossiers]"
disable-model-invocation: true
---

# Audit de sécurité

Perform a security audit for the files or directories specified in $ARGUMENTS

## Steps

1. Read the files at path: $ARGUMENTS
2. Identify security risks
3. Generate or update a markdown document into doc/reviews. If the repository is public, do not write the report there: ask the user where to keep it.
4. List the problems found during the analysis
5. Manage a todo list with problems ordered by decreasing criticality to keep track of the mitigations.
