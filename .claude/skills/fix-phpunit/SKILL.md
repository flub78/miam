---
name: fix-phpunit
description: Corrige un test Pest ou PHPUnit en échec, sans jamais affaiblir le test.
argument-hint: "[test ou fichier]"
disable-model-invocation: true
---

# Corriger un test en échec

Test ou fichier (facultatif) : $ARGUMENTS

Fixes issues related to Pest or PHPUnit tests, such as test failures, flakiness, or configuration problems.

## Steps

1. find the failing tests: `build/reports/junit.xml` if it is recent (written by `composer qa:report`), otherwise run `php artisan test --compact`
2. choose one of the failing tests to fix, or the one given as argument
3. read the test file and understand the test logic
4. identify the root cause of the failure (e.g., application bug, database state left by another test, fixture or environment problem)
5. fix the cause. Change the test only when the test itself is wrong (setup, fixtures, environment) or the expected behavior has changed, and say so explicitly; never weaken it to make it pass (see "Never game the tests" in CLAUDE.md). If the failure is an application code error, ask for confirmation before fixing the application.
6. run the test suite to ensure the fix resolves the issue and does not introduce new failures
