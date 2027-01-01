---
name: scaffold
description: Crée une entité complète (migration, modèle, fabrique, politique d'accès, écran Filament, tests) à partir d'une description ou d'une table existante.
argument-hint: "<description de l'entité, ou nom d'une table>"
disable-model-invocation: true
---

# Créer une entité

Entité demandée : $ARGUMENTS

Le résultat est un point de départ, à relire et à adapter. Les générateurs de Laravel et de Filament font l'essentiel ; ces étapes corrigent ce qu'ils font mal.

## 1. Cadrer, sans rien écrire

1. Lire une entité voisine de l'application (modèle, politique, ressource, tests) et suivre ses conventions : langue des noms, organisation des dossiers, Pest ou PHPUnit. À défaut : noms de classes, tables et colonnes en anglais, textes affichés en français.
2. Chercher la table dans le schéma et dans les migrations, et la classe dans `app/Models`. Si la table existe, partir de ses colonnes : aucune migration de création en double. Table présente dans la base mais dans aucune migration : le signaler, car les tests et une nouvelle installation ne l'auront pas, et proposer une migration qui la crée si elle n'existe pas. Colonnes d'audit manquantes : proposer une migration séparée.
3. Lister les fichiers à créer. **Si l'un d'eux existe, s'arrêter et demander quoi en faire.** Les générateurs ne protègent pas l'existant : `make:filament-resource --no-interaction` écrase une ressource sans prévenir, même sans `--force`, et `make:model --migration` ajoute une seconde migration de création.
4. Présenter à l'utilisateur, puis **attendre son accord** :
   - colonnes : type, obligatoire ou non, unicité, valeur par défaut ;
   - relations, et effet de la suppression de l'élément lié ;
   - panel visé (administration ou application) ;
   - règle d'accès : qui voit, crée, modifie, supprime ;
   - fichiers à créer.

Ne demander que ce que la description et l'application ne disent pas.

## 2. Migration, si la table n'existe pas

1. `php artisan make:model <Modele> --migration --factory --policy --no-interaction`. Si la table existe, sans `--migration`.
2. Compléter la migration : colonnes, index, clés étrangères avec leur règle de suppression, `$table->timestamps()`, `$table->auditColumns()`, et un `down()` qui défait tout.
3. `php artisan laraskel:migrations` doit être vert.

## 3. Modèle, fabrique, politique d'accès

- **Modèle** : trait `Laraskel\Users\Models\Concerns\TracksAuthor` ; `$fillable` sans `created_by` ni `updated_by` ; `casts()` ; relations typées, avec leur réciproque si elle est utile ; PHPDoc des propriétés.
- **Fabrique** : une valeur plausible pour chaque colonne obligatoire, `unique()` pour les colonnes uniques.
- **Politique** : la règle validée au cadrage. Le générateur refuse tout : n'ouvrir que ce qui est prévu. Supprimer `restore` et `forceDelete` sans suppression douce. Déclarer `deleteAny` si la liste permet la suppression groupée : sans cette méthode, Filament l'autorise à tous ceux qui voient la liste. Si la règle dépend de la ligne (« pas un élément emprunté »), retirer la suppression groupée, ou lui ajouter `authorizeIndividualRecords()` : elle ne vérifie pas chaque ligne.

## 4. Écran Filament

**Où écrire.** Le panel doit découvrir un dossier de l'application ; sinon, la ressource est créée **dans la brique `laraskel-users`** (`vendor/flub78` ou `packages/users`).
- Panel de l'application : son fournisseur appelle déjà `discoverResources()` ; relever le dossier et l'espace de noms.
- Panel d'administration : si l'application n'a pas encore de plugin pour ses écrans, créer `app/Filament/Admin/ApplicationPlugin.php` (`Filament\Contracts\Plugin`), dont `register()` appelle `$panel->discoverResources(in: app_path('Filament/Admin/Resources'), for: 'App\Filament\Admin\Resources')`. Le déclarer dans `AppServiceProvider::register()` : `$this->app->tag([ApplicationPlugin::class], PanneauAdministration::TAG_PLUGINS)`.

**Générer.** `--generate` lit la table dans la base. Pour ne pas modifier celle du poste, utiliser une base temporaire :

```bash
test ! -e bootstrap/cache/config.php    # sinon les variables ci-dessous sont ignorées : php artisan config:clear

export DB_CONNECTION=sqlite DB_DATABASE="$(mktemp --suffix=.sqlite)"
php artisan migrate --force --no-interaction
php artisan make:filament-resource <Modele> --generate --panel=<panel> \
    --resource-namespace='<espace de noms>' --record-title-attribute=<colonne> --no-interaction
rm "$DB_DATABASE"; unset DB_CONNECTION DB_DATABASE
```

Tout lancer dans la même session de terminal. Si la table n'existe que dans la base du poste, sans migration, lancer seulement `make:filament-resource`, sans ces variables : il ne fait que lire. Vérifier avec `git status` que tout est dans `app/`.

**Corriger le code généré.**
- Retirer `created_by` et `updated_by` du formulaire : ils ne se saisissent jamais. Dans la liste, les retirer ou afficher le nom de l'auteur.
- Clé étrangère : `Select::make('…_id')->relationship(…)->searchable()` au lieu d'un nombre ; dans la liste, le nom de l'élément lié.
- Validation, absente du code généré : `maxLength()` selon la colonne, `unique()`, bornes des nombres et des dates, messages explicites. Retirer `required()` d'un interrupteur.
- Montants : `€` et `money('EUR')` au lieu de `$`. Dates : `d/m/Y`.
- Textes en français : `$modelLabel` en minuscules (« Créer matériel »), `$pluralModelLabel` et `$navigationLabel` avec une majuscule (titre de la liste, menu), `$hasTitleCaseModelLabel = false`, chaque `label()`, liste vide. Choisir l'icône et le groupe de navigation.
- Garder dans la liste les colonnes utiles ; sur mobile, n'en garder que deux environ (`->visibleFrom('md')` sur les autres), pour que les actions restent à l'écran. Au-delà de quatre ou cinq colonnes, mettre les actions en icônes (`->iconButton()`) : sinon la dernière est coupée.

**Saisie hors de Filament** (route web ou API) : ajouter une `FormRequest` avec les mêmes règles. Sinon, ne pas en créer.

## 5. Tests

Avec les fabriques, un scénario Gherkin par test et une annotation `@feature` :
- créer, afficher dans la liste, modifier, supprimer, en vérifiant la base et l'auteur enregistré ;
- saisies refusées : champ obligatoire vide, doublon, valeur hors bornes ;
- accès refusé à chaque profil exclu : par l'adresse de l'écran **et** pour chaque action interdite.

Ajouter des tests du modèle seulement s'il porte une logique propre.

## 6. Terminer

1. `vendor/bin/pint --dirty --format agent`, `php artisan laraskel:doc-tests` puis `--format=html`, `composer qa`.
2. Contrôler l'écran dans un navigateur : création, erreur de saisie, liste (actions entièrement visibles), affichage mobile. Avec une base temporaire, `php artisan serve` ne transmet pas `DB_DATABASE` : lancer `php -S 127.0.0.1:8000 ../vendor/laravel/framework/src/Illuminate/Foundation/resources/server.php` depuis `public/`.
3. Ne pas migrer la base du poste sans accord : donner la commande (`php artisan migrate`).
4. Donner à l'utilisateur les fichiers créés, les vérifications faites, et ce qu'il doit relire : règles métier, règle d'accès, textes.
