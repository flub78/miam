# Conventions du projet Miam

Règles propres à Miam. Les règles communes Laraskel (validation, git, base de
données, UX, documentation, tests, qualité) sont héritées : section « Laraskel —
règles communes » du bloc Boost ci-dessous, mise à jour par `php artisan
boost:update`. Ne pas les recopier ici ; ne pas éditer le bloc à la main, et ne
jamais écrire le nom de sa balise dans cette partie (la régénération remplace tout
depuis sa première occurrence).

## Aperçu du projet

Miam est une application de suivi de poids et de calories, utilisable sur PC et
smartphone, premier projet bâti sur Laraskel (`../laraskel`). Voir le
[README](README.md) et le [PRD](doc/prds/suivi-poids-calories.md).

## Écarts assumés aux règles communes

- **Tests — `RefreshDatabase` plutôt que `DatabaseTransactions`.** La suite tourne sur
  SQLite `:memory:` (`phpunit.xml`) : `Tests\TestCase` applique `RefreshDatabase`, qui
  migre une base jetable puis annule chaque test dans une transaction. La règle commune
  (« contre une base partagée : `DatabaseTransactions` ») vise l'exécution sur une copie
  de production, qui ne concerne pas cette suite ; un test lancé contre une base
  persistante doit, lui, la respecter.

## Spécificités

- **Relation avec Laraskel.** Miam `require` un sous-ensemble des briques Laraskel
  (packages Composer, en *path repository* `../laraskel/packages/*` pendant la phase de
  développement). On étend le cœur **par composition** (`class User extends BaseUser`),
  jamais en modifiant le code d'un package : un besoin d'évolution du cœur se traite dans
  `laraskel`, pas par contournement dans Miam.
- **Diagrammes.** Avant tout commit touchant un `.puml`, lancer
  `vendor/bin/laraskel-puml --check` (échoue si une image est absente ou obsolète).

<laravel-boost-guidelines>
=== foundation rules ===

# Laravel Boost Guidelines

The Laravel Boost guidelines are specifically curated by Laravel maintainers for this application. These guidelines should be followed closely to ensure the best experience when building Laravel applications.

## Foundational Context

This application is a Laravel application running on PHP 8.5. You are an expert with the Laravel ecosystem. Always use the APIs that match the installed major version of each package — do not assume a version.

Before relying on a package's API, confirm its installed version:
- PHP packages: run `composer show --direct` to list direct dependencies with versions, or `composer show <vendor/package>` for a single package.
- JS packages: check `package.json` for the installed versions.

## Skills Activation

This project has domain-specific skills available in `**/skills/**`. You MUST activate the relevant skill whenever you work in that domain—don't wait until you're stuck.

## Conventions

- You must follow all existing code conventions used in this application. When creating or editing a file, check sibling files for the correct structure, approach, and naming.
- Use descriptive names for variables and methods. For example, `isRegisteredForDiscounts`, not `discount()`.
- Check for existing components to reuse before writing a new one.

## Verification Scripts

- Do not create verification scripts or tinker when tests cover that functionality and prove they work. Unit and feature tests are more important.

## Application Structure & Architecture

- Stick to existing directory structure; don't create new base folders without approval.
- Do not change the application's dependencies without approval.

## Frontend Bundling

- If the user doesn't see a frontend change reflected in the UI, it could mean they need to run `npm run build`, `npm run dev`, or `composer run dev`. Ask them.

## Documentation Files

- You must only create documentation files if explicitly requested by the user.

## Replies

- Be concise in your explanations - focus on what's important rather than explaining obvious details.

=== boost rules ===

# Laravel Boost

## Tools

- Laravel Boost is an MCP server with tools designed specifically for this application. Prefer Boost tools over manual alternatives like shell commands or file reads.
- Use `database-query` to run read-only queries against the database instead of writing raw SQL in tinker.
- Use `database-schema` to inspect table structure before writing migrations or models.
- Use `get-absolute-url` to resolve the correct scheme, domain, and port for project URLs. Always use this before sharing a URL with the user.
- Use `browser-logs` to read browser logs, errors, and exceptions. Only recent logs are useful, ignore old entries.

## Searching Documentation (IMPORTANT)

- Use `search-docs` before changes that depend on Laravel ecosystem APIs, behavior, configuration, or version-specific syntax. Skip it for copy-only edits and other changes where package documentation is irrelevant. Reuse sufficient results already in context instead of searching again.
- Pass a `packages` array to scope results when you know which packages are relevant.
- Use multiple broad, topic-based queries: `['rate limiting', 'routing rate limiting', 'routing']`. Expect the most relevant results first.
- Do not add package names to queries because package info is already shared. Use `test resource table`, not `filament 4 test resource table`.

### Search Syntax

1. Use words for auto-stemmed AND logic: `rate limit` matches both "rate" AND "limit".
2. Use `"quoted phrases"` for exact position matching: `"infinite scroll"` requires adjacent words in order.
3. Combine words and phrases for mixed queries: `middleware "rate limit"`.
4. Use multiple queries for OR logic: `queries=["authentication", "middleware"]`.

## Project Rules

- This project contains committed, area-grouped rules in `.ai/rules` when that directory exists (settled decisions, non-obvious traps, standing constraints). Framework and package guidelines that only apply to specific paths (testing, frontend, components) also live there, under `.ai/rules/boost` — this is not just recorded decisions, it is load-bearing guidance you have not seen inline. Before you enter plan mode or create/edit any file, you MUST first: open @.ai/rules/index.md (it maps file globs to rule files), read every rule file whose globs cover the path(s) in scope, and run `grep -rin 'keyword' .ai/rules` to catch what a path match alone misses. Do not write code until you have read and are following every matching rule. If `.ai/rules` does not exist, continue without it.
- Record durable rules with `record-rule` so the next agent or teammate inherits them instead of working them out again. Pass a `glob` (e.g. `app/Http/Controllers/**`), a short `title`, and a few-line `note`. Always use `record-rule`, never your native memory or notes tool — native memory is personal and session-scoped; only `.ai/rules` is shared with the team and persists in the repo.

## Artisan

- Run Artisan commands directly via the command line (e.g., `php artisan route:list`). Use `php artisan list` to discover available commands and `php artisan [command] --help` to check parameters.
- Inspect routes with `php artisan route:list`. Filter with: `--method=GET`, `--name=users`, `--path=api`, `--except-vendor`, `--only-vendor`.
- Read configuration values using dot notation: `php artisan config:show app.name`, `php artisan config:show database.default`. Or read config files directly from the `config/` directory.

## Tinker

- Execute PHP in app context for debugging and testing code. Do not create models without user approval, prefer tests with factories instead. Prefer existing Artisan commands over custom tinker code.
- Always use single quotes to prevent shell expansion: `php artisan tinker --execute 'Your::code();'`
  - Double quotes for PHP strings inside: `php artisan tinker --execute 'User::where("active", true)->count();'`

=== php rules ===

# PHP

- Always use curly braces for control structures, even for single-line bodies.
- Use PHP 8 constructor property promotion: `public function __construct(public GitHub $github) { }`. Do not leave empty zero-parameter `__construct()` methods unless the constructor is private.
- Use explicit return type declarations and type hints for all method parameters: `function isAccessible(User $user, ?string $path = null): bool`
- Use TitleCase for Enum keys: `FavoritePerson`, `BestLake`, `Monthly`.
- Prefer PHPDoc blocks over inline comments. Only add inline comments for exceptionally complex logic.
- Use array shape type definitions in PHPDoc blocks.

=== deployments rules ===

# Deployment

- Laravel can be deployed using [Laravel Cloud](https://cloud.laravel.com/), which is the fastest way to deploy and scale production Laravel applications.

=== tests rules ===

# Test Enforcement

- Test every code change by adding or updating a test.
- Run the affected tests and ensure they pass.
- Test the changed behavior and its important failure modes, but do not add tests beyond them.
- Read the `testing-best-practices` skill before writing tests.

=== laravel/core rules ===

# Do Things the Laravel Way

- Use `php artisan make:` commands to create new files (i.e. migrations, controllers, models, etc.). You can list available Artisan commands using `php artisan list` and check their parameters with `php artisan [command] --help`.
- If you're creating a generic PHP class, use `php artisan make:class`.
- Pass `--no-interaction` to all Artisan commands to ensure they work without user input. You should also pass the correct `--options` to ensure correct behavior.

### Model Creation

- When creating new models, create useful factories and seeders for them too. Ask the user if they need any other things, using `php artisan make:model --help` to check the available options.

## APIs & Eloquent Resources

- For APIs, default to using Eloquent API Resources and API versioning unless existing API routes do not, then you should follow existing application convention.

## URL Generation

- When generating links to other pages, prefer named routes and the `route()` function.

## Testing

- When creating models for tests, use the factories for the models. Check if the factory has custom states that can be used before manually setting up the model.
- Faker: Use methods such as `$this->faker->word()` or `fake()->randomDigit()`. Follow existing conventions whether to use `$this->faker` or `fake()`.
- When creating tests, make use of `php artisan make:test [options] {name}` to create a feature test, and pass `--unit` to create a unit test. Most tests should be feature tests.

## Vite Error

- If you receive an "Illuminate\Foundation\ViteException: Unable to locate file in Vite manifest" error, you can run `npm run build` or ask the user to run `npm run dev` or `composer run dev`.

=== pint/core rules ===

# Laravel Pint Code Formatter

- If you have modified any PHP files, you must run `vendor/bin/pint --dirty --format agent` before finalizing changes to ensure your code matches the project's expected style.
- Do not run `vendor/bin/pint --test --format agent`, simply run `vendor/bin/pint --format agent` to fix any formatting issues.

=== phpunit/core rules ===

# PHPUnit

- This project uses PHPUnit. Create tests with `php artisan make:test --phpunit {name}`.
- Do not include the test suite directory in `{name}`. Use `SomeFeatureTest`, not `Feature/SomeFeatureTest`.
- Read the `testing-best-practices` skill for guidance on coverage, naming, structure, dependency isolation, and review.

## Running Tests

- Run the narrowest set of tests that covers the change. Pass a file path or `--filter=testName` to `php artisan test --compact`.
- Rerun a test after each change to it.
- Run `vendor/bin/phpunit` to call the test runner directly. It accepts the same file path and `--filter=testName` arguments.

=== flub78/laraskel-dev/core rules ===

# Laraskel — règles communes

Règles de développement et de qualité héritées par toute application bâtie sur Laraskel
(et par Laraskel lui-même). Source unique : `flub78/laraskel-dev`
(`resources/boost/guidelines/core.md`), injectée par `php artisan boost:update`.
Une application ne les recopie pas : elle porte ses écarts et spécificités au-dessus du
bloc Boost de son `CLAUDE.md` / `AGENTS.md`.

## Politique de validation des changements

- When the user asks to "Analyze", "Suggest a fix", "Investigate", "Propose", or "Review", provide findings or recommendations only — do not change code or files.
- Only implement changes when explicitly instructed: "Apply the fix", "Implement this", "Fix this issue", "Update the code", etc. If it is unclear whether you should implement, ask first.
- Do only what is instructed: do not add features, refactor, change design, or create extra documents beyond what was requested. If you notice unrelated improvements, refactors, or missing pieces, ask for permission before doing them.

## Suggestions d'amélioration

Improvements are proposed, never applied without approval.

- At the end of an implementation request, give 0 to 3 suggestions, only if they deserve attention: no suggestion is better than a weak one. Do not explore on purpose; start from what was already read for the task.
- Reason at three levels: the **detail** being touched, the **feature** and user journey it belongs to, the **system** (something maintained twice by hand, an artifact or step without purpose, an avoidable detour for the user, an organization that the request reinforces but that should be questioned).
- First check `doc/suggestions.md`, if it exists: do not propose a refused idea again, unless a new fact changes the picture (say so).
- Format, one line each: **[domain] idea**: benefit; cost S/M/L; first step.
- Suggestions about the work in progress: ask the user to accept or reject them; an accepted one joins the current work, a rejected one is dropped. For the others, ask whether to record them in `doc/suggestions.md`; never write to that file without approval.
- `doc/suggestions.md` holds ideas that are not decided work (decided work goes to `doc/todo.md`): an index table and one card per suggestion (stable id `S-NNN`, status, date, finding, proposal, benefits, cost, first step, decision). Create it with the first approved suggestion. Never delete a card: change its status (proposée, acceptée, faite, reportée, refusée) and record the reason, or the commit when done.

## Séparation des responsabilités

Un module (package, classe, page, document) fait **une et une seule chose**. La règle vaut pour les PRD, le design, le code et les tests, dans Laraskel comme dans les applications.

- Son rôle se dit en une phrase, sans « et ». Sinon, le découper, ou proposer le découpage à l'utilisateur si le module existe déjà.
- Un module de service ne connaît pas ses utilisations : ni code, ni exigence, ni option, ni nom propre à un client. Le besoin d'un client se traite chez le client, ou devient une capacité générale du service.
- Les dépendances vont dans un seul sens, de l'utilisation vers le service (application → brique → brique plus générale), jamais en cycle. Quand le service a besoin d'une décision du client (droits d'accès, par exemple), il définit un point d'extension et le client y répond.
- Exemple : une médiathèque stocke et sert des fichiers ; elle ne sait pas qu'un éditeur de texte ou un assistant IA les utilise.
- Avant de livrer un PRD, un design ou un module, relire chaque élément : « est-ce le rôle de ce module, ou celui d'un de ses clients ? »

## Dépendances entre modules

Une application n'installe que les modules utiles. Un module absent rend ses fonctionnalités indisponibles, rien de plus.

- Chaque module documente ses dépendances dans son design et dans le guide du développeur : **obligatoires** (il ne fonctionne pas sans) et **facultatives** (elles ajoutent des fonctionnalités). Pour chaque facultative : ce qu'elle apporte, et ce qui se passe sans elle.
- Une dépendance est facultative dès que le module garde un intérêt sans elle. Dans `composer.json` : `require` pour les obligatoires, `suggest` pour les facultatives, avec la fonctionnalité ajoutée.
- Sans une dépendance facultative : aucune erreur, aucun bouton sans effet, aucune donnée perdue. Un test le vérifie.
- Ne pas supposer qu'une application utilise un module parce qu'il existe ou qu'un autre module sait s'en servir.

## Contrôle de version (git)

- AI agents may create commits, but must **never** run `git push` except if explicitly instructed. Pushing to the remote is the user's decision, taken explicitly for a given batch of work — a request to "implement", "do lot X" or "run the tests" is not a request to push.
- Never commit directly on the default branch (`main`) except if explicitly instructed: create a topic branch first.
  Exception: a change that only touches documentation (Markdown files, diagrams and their images) may be committed directly on `main`. As soon as code, tests or configuration change too, use a topic branch.
- If a change genuinely cannot be validated without reaching the remote (e.g. exercising a CI workflow), stop and ask the user to push, rather than doing it.

## Conventions de base de données

- Every new database table must include audit columns: `created_at` / `updated_at` (timestamps) and `created_by` / `updated_by` (references to the user who created/last updated the row).

## Expérience utilisateur

- Never reject a user action silently. The result of every action (success or failure) must be obvious to the user.
- All error messages must be descriptive and contain enough information, so the user can fix the error.

## Fichiers de documentation

- You must only create documentation files if explicitly requested by the user.
- documentation is maintained in Markdown format. Use PlantUML for diagrams. Keep each `.puml` source and its generated image versioned together; regenerate images locally with `vendor/bin/laraskel-puml` (or `bin/puml.sh` in Laraskel). CI checks that a modified `.puml` is committed with its refreshed image (it does not render).
- the document must be managed in the doc directory, under design for design notes, prds for product requirements, plans for development plans and users for user documentation.
- PRDs must only contains functional requirements and describe the feature use cases. Do not include design elements in PRDs.
- Plans must describes the implementations steps and have checkboxes associated with every steps to monitor the progresses. While working through a plan, do not create extra summary or to-do documents — update the plan itself. When adding new work to a plan, restructure it if needed so it doesn't read as patched-on.
- Design notes contain design information. Stay minimalist and focused on architecture, not implementation details; include code only when necessary to understand the design. Use PlantUML diagrams for database schemas and class relationships when useful, and enforce clear separation of concerns between components.
- When there are several design possibilities, design notes must contain a short description of the alternatives and indicate why they have not been chosen.
- When a PRD, design note, or plan is modified, check the linked documents (PRD/design/plan) for the same feature and update them too if they are impacted.
- Keep the documentation concise and documents only the important points. Avoid redundancy and use links to others documents instead of repeating the information.
- User documentation should be oriented with How-to sections rather than describing in detail all options and parameters. When required include reference documentation.
- PlantUML diagrams live in `.puml` files under a `diagrams` subdirectory next to the document that uses them; generate the images and embed/link them in the document so they render on GitHub.
- Before creating or modifying a diagram, read `vendor/flub78/laraskel-dev/doc/conventions-plantuml.md` and follow it: diagram types, meaning of each arrow, legend when a diagram departs from the convention, and link to the conventions directly under each image. Existing diagrams are brought into line when they are modified.
- Mockups: sketch UI mockups in ASCII art; build interactive prototypes as self-contained HTML files.
- Plans d'implémentation, les plans doivent comprendre la description détaillée des étapes d'implémentation, pas à pas. Ils doivent être organisés en lots de livraison. Chaque lot doit comprendre ses tests et la documentation utilisateur.
- Lorsque plusieurs options seront possibles pour un paramètre de configuration, une option dans le logiciel, etc. toutes les options devront être listées.
- Pour l'instant la documentation de développement et utilisateur doit être rédigée en français.

## Tests

- Delete temporary tests created only to investigate or debug an issue once you're done with them, unless you and the user agree to keep them as regression tests.
- Tests must be able to run on a copy of the production database, they should insure that they let the database in the state in which they found it. They should not delete tables or data without restoring them and should delete the data that they have created after execution. Tests must not depend on the database's initial state (existing rows, row counts, specific IDs); they must set up any data they need themselves (e.g. via factories) and assert only on the data they created. Of course during the test development, it is possible that buggy tests corrupt the test database that will have to be restored but it is an accepted risk.
- all feature, bug fix and development steps must be reasonably tested. It means that all the nominal use cases must be covered by at least one test and the behavior of each module or feature must have been tested against incorrect usage.
- When fixing bugs, start by writing a test or modifying an existing one to show the problem, then fix the code and check that test passes. Keep these tests for non regression checks. Use TDD for bug fixes.
- TDD is a good practice that must be used for bug fixing and is also recommended for new developments.
- **Never game the tests**: a test passes because the code implements the specification, never by any other means. Forbidden:
  - modifying, weakening, skipping or deleting a test to make it pass (assertion, expected value, timeout, `skip()`, `todo()`, `markTestSkipped()`…);
  - tampering with comparisons, `__toString`, expectations or the test framework so that an assertion succeeds;
  - keeping hidden state between calls (static variables, counters, files) to return what the test expects instead of computing it;
  - hard-coding the expected output for the values, ids or fixtures used by the tests.

  If a test contradicts the specification, the PRD or the design, or cannot pass without one of these tricks, stop and report the conflict to the user. A test changes only when the expected behavior has changed or when the test itself is wrong (setup, fixtures, environment); say so explicitly.
- **Test the behavior, not the source**: a test never reads or copies the application's source code to check it, and never merely checks that a file, class, method or parameter exists. If an existing test of this kind breaks during a refactoring, replace it with a behavior test; never bend the code to satisfy it. Checking files that the code under test generates is a behavior test.
  Exception, architecture guards: a test may inspect the source to enforce a project-wide rule that no behavior test can check (prefer Pest `arch()` when available). Its header comment states the rule and why behavior cannot check it.
- The goal of the test suite is to be relatively confident that a version can be deployed without breaking the production.
- Measure line coverage with `composer test:coverage`, and maintain a document on the features test coverage for end to end tests.
- Before claiming a feature is complete, run the feature/unit tests (and a manual browser check for UI changes) that demonstrate it actually works. If something fails, reproduce and fix it before reporting completion. Keep these tests in the suite for future regression testing.

## Contrôles qualité

- Before each commit run `composer qa` (Pint + PHPStan + migration checks + Unit/Feature tests); it must be green. `composer qa:fix` formats then re-checks; `composer qa:report` also writes reports to `build/reports/`.
- The quality tooling (base `pint.json` / PHPStan configuration, `vendor/bin/laraskel-*` scripts, CI workflow templates) comes from `flub78/laraskel-dev`. Check an application against it with `php artisan laraskel:outillage --check`; never weaken a shared configuration locally without recording why.

## Code applicatif (`app/**`)

### Français dans tout le code

Rédiger en français les commentaires, les blocs PHPDoc, les signatures et descriptions des commandes Artisan, les messages d'exception et toute chaîne destinée à l'utilisateur.

### Jamais d'échec silencieux

Ne jamais rejeter une action utilisateur en silence : le résultat de chaque action, succès ou échec, doit être visible par l'utilisateur. Les messages d'erreur sont descriptifs et contiennent de quoi corriger le problème (valeurs admises, fichier ou document à consulter).

## Migrations (`database/migrations/**`)

### Colonnes d'audit obligatoires

Toute nouvelle table porte `created_at` + `updated_at` (`$table->timestamps()`) et `created_by` + `updated_by` référençant l'utilisateur qui a créé puis modifié la ligne en dernier. Les migrations du framework (`users`, `cache`, `jobs`) sont antérieures à cette règle et exemptées.

### Migrations réversibles et contrôlées

`php artisan laraskel:migrations` (inclus dans `composer qa`) exécute les migrations sur une base temporaire : il refuse une table sans colonnes d'audit et une annulation qui ne ramène pas exactement à la structure précédente.
- `down()` défait tout ce que fait `up()`, index et clés étrangères compris.
- Migration vraiment impossible à annuler : `return new #[Irreversible('raison')] class extends Migration` (`Laraskel\Core\Database\Irreversible`), avec un `down()` qui lève une exception.
- Table d'un package tiers : l'exempter avec sa raison dans `config/laraskel-dev.php` (`sans_audit`). Ne jamais exempter une table du projet pour faire passer le contrôle.
- Le contrôle tourne sur une base vide : une migration qui transforme des données exige son propre test.

### Vendor package migrations are exempt from audit columns

The audit-columns rule (created_by/updated_by on every new table) applies to migrations written for this project. Migrations published by third-party packages (spatie/laravel-permission's create_permission_tables, Fortify, etc.) are left as the package ships them — same exemption as the framework tables (users, cache, jobs). Role-assignment auditing is handled separately (FR-15 of gestion-utilisateurs-roles.md), not by adding columns to spatie tables.

### Use the auditColumns() Blueprint macro for created_by/updated_by

The flub78/laraskel-core package (CoreServiceProvider) registers Blueprint macros auditColumns() and dropAuditColumns(); the skeleton app consumes that package like any derived application. In a new table's migration, call $table->auditColumns() (adds nullable created_by/updated_by FKs to users, nullOnDelete) instead of hand-writing them; use $table->dropAuditColumns() in down(). The model-side trait that fills these from Auth::id() is Laraskel\Users\Models\Concerns\TracksAuthor (flub78/laraskel-users package); use it on audited models.

## Tests (fichiers) (`tests/**`)

### Isolation et propriété des données de test

Les tests doivent pouvoir tourner sur une copie de la base de production et la laisser dans l'état où ils l'ont trouvée.
- Ne jamais dépendre de l'état initial de la base (lignes existantes, comptes, IDs) ; monter ses données via des factories et n'asserter que sur ce qu'on a créé.
- Nettoyer après exécution les données créées ; ne jamais supprimer tables ou données sans les restaurer.
- Contre une base partagée : utiliser `DatabaseTransactions`, pas `RefreshDatabase` ni `migrate:fresh`.
- Fixtures fichier sous `sys_get_temp_dir()` + `uniqid()`, retirées en `afterEach` (`tearDown()` avec PHPUnit).
- Supprimer tout fichier créé par le test, y compris ceux que produit le code testé (PDF, exports, fichiers téléversés) et y compris en cas d'échec ; ne jamais modifier ni supprimer un fichier préexistant. Un fichier que le test ne peut pas supprimer (droits du serveur web) est un bug à corriger, pas une fuite acceptable.
- TDD pour les corrections de bug : écrire d'abord le test qui échoue, puis corriger.
- Supprimer les tests créés uniquement pour investiguer un bug une fois l'investigation terminée.
- Lancer les tests concernés avant d'annoncer une fonctionnalité comme terminée.

### Scénario Gherkin au-dessus de chaque test

Tout nouveau test porte, dans un commentaire en bloc placé juste au-dessus de lui, un scénario en français : `Scénario: …`, puis une étape par ligne (`Étant donné`, `Quand`, `Alors`, `Et`, `Mais`). Un test modifié qui n'en a pas en reçoit un.
- Décrire le comportement attendu, du point de vue de l'utilisateur ou d'une règle métier, jamais le code : ni classe, méthode, table, colonne, route, sélecteur ou valeur technique. Le scénario reste valable si l'implémentation change.
- Décrire ce que le test vérifie vraiment, pas ce que son nom annonce. Si l'écart révèle un défaut du test, le signaler à l'utilisateur.
- Fonctionnalité : une annotation `@feature Nom` par fichier, en français, dans un commentaire séparé (en-tête du fichier Pest, classe PHPUnit). Réutiliser un nom déjà présent dans `doc/testing/tests.md`.
- Régénérer les pages versionnées et les committer avec les tests : `php artisan laraskel:doc-tests` (Markdown) et `php artisan laraskel:doc-tests --format=html`. Ne pas les modifier à la main ; en cas de conflit de merge, les régénérer.

### Tests par événements observables

En complément des tests classiques, un test peut vérifier les événements métier émis par le code (`Event::fake([...])`). Ne l'employer que s'il montre ce que la réponse ou la base ne montrent pas, mais y penser pour : une décision invisible dans le résultat (règle ou remise appliquée), ce qui ne doit pas arriver (double traitement, avertissement PHP), un traitement asynchrone ou nocturne, du code hérité difficile à isoler.
- Un événement dit ce que le code prétend avoir fait : pour un résultat enregistré, vérifier aussi la base.
- Nommer des faits métier, pas des étapes techniques ; vérifier le nom et les données, jamais une phrase de log.
- Événement qui affirme un résultat : l'émettre après validation de la transaction (`ShouldDispatchAfterCommit`).
- Ne jamais conclure d'une absence seule : vérifier aussi un événement positif (traitement terminé).
- Pas de données personnelles inutiles dans un événement.
- Ajouter des événements au code applicatif pour les seuls besoins d'un test : le proposer à l'utilisateur d'abord.

## Documentation (fichiers) (`doc/**`)

### Conventions de documentation

Ne créer un fichier de documentation que si l'utilisateur le demande explicitement. Rédiger en français.
- `prds/` : exigences fonctionnelles et cas d'usage uniquement, aucun élément de design.
- `plans/` : étapes d'implémentation pas à pas, organisées en lots de livraison avec cases à cocher ; mettre à jour le plan lui-même, pas de document de synthèse ou de todo à côté.
- `design/` : architecture, minimaliste ; lister les alternatives écartées et pourquoi.
- `users/` : orienté how-to.
- Diagrammes PlantUML : sources `.puml` dans un sous-dossier `diagrams/` voisin du document ; régénérer les images avec `vendor/bin/laraskel-puml` (`bin/puml.sh` dans Laraskel) et committer `.puml` + `.png` ensemble (la CI vérifie qu'ils changent dans le même diff).
- Notation des diagrammes (types, flèches, légende, lien sous l'image) : `vendor/flub78/laraskel-dev/doc/conventions-plantuml.md`, à lire avant de créer ou modifier un diagramme.
- Quand un PRD, un design ou un plan change, mettre à jour les documents liés.

</laravel-boost-guidelines>
