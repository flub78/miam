# Miam

Application de suivi de poids et de calories, utilisable sur PC et smartphone, bâtie
sur [Laraskel](https://github.com/flub78/laraskel). Voir le
[PRD](doc/prds/suivi-poids-calories.md) et la
[documentation utilisateur](doc/users/README.md).

## Lancer le projet en local

### Démarrer

Une fois le projet installé (sinon, commencer par les [prérequis](#prérequis) et
l'[installation](#installation)) :

```bash
composer dev
```

Lance le serveur, la file d'attente, les logs et Vite (rechargement à chaud).
L'application répond sur <http://localhost:8000> :

- `/app` — l'application ;
- `/admin` — le panel d'administration (comptes, journal des échanges avec l'assistant,
  test d'e-mail), réservé aux administrateurs.

### Prérequis

- PHP ≥ 8.4.1 avec les extensions habituelles de Laravel (dont `pdo_sqlite`), ainsi que
  `intl` et `zip` ; Composer, Node.js et npm ;
- le dépôt **laraskel cloné à côté de Miam** : Miam consomme les packages Laraskel en
  *path repository* (`../laraskel/packages/*`).

```bash
git clone https://github.com/flub78/laraskel.git
git clone https://github.com/flub78/miam.git
cd miam
```

### Installation

```bash
composer setup
```

Cette commande installe les dépendances PHP, crée `.env` depuis `.env.example`, génère
la clé de l'application, applique les migrations (base SQLite
`database/database.sqlite` par défaut), installe les dépendances JavaScript et compile
les assets.

### Créer un administrateur

Il n'y a pas d'inscription libre : créez le premier compte administrateur.

```bash
php artisan laraskel-users:creer-admin vous@example.com --name="Vous"
```

Un lien de définition du mot de passe est envoyé par e-mail ; en local
(`MAIL_MAILER=log`), il se trouve dans `storage/logs/laravel.log`.

### Ou charger les comptes de démonstration

Pour disposer de comptes et de données d'exemple, activer le mode démo puis charger
les données :

```bash
# dans .env : LARASKEL_DEMO=true
php artisan config:clear
php artisan laraskel:demo
```

La commande liste ensuite les pages à visiter. Comptes créés :

| E-mail | Rôle | Mot de passe |
| --- | --- | --- |
| `admin@demo.laraskel.test` | admin (accès à `/admin`) | `demo-laraskel` |
| `utilisateur@demo.laraskel.test` | user | `demo-laraskel` |

Le compte `utilisateur@demo.laraskel.test` reçoit trois mois de suivi (profil,
objectifs, pesées, tours de taille, masses grasses, vacances en suspension, repas) : tous les graphiques du tableau de
bord ont du contenu. Relancer la commande recrée ces données à partir du jour courant.

Le mot de passe se change avec `LARASKEL_DEMO_PASSWORD`. En mode démo, il est affiché en
clair sur la page d'accueil : ne jamais activer ce mode sur une base contenant des
données réelles.

### Mettre à jour

Après avoir récupéré une nouvelle version, mettre à jour laraskel **et** Miam, puis
réinstaller les dépendances, appliquer les nouvelles migrations et recompiler les
assets :

```bash
git -C ../laraskel pull
git pull
composer install
php artisan migrate
npm install --ignore-scripts
npm run build
```

`php artisan migrate` ajoute seulement les tables et colonnes manquantes, sans effacer
les données. Sans cette étape, les nouveaux écrans et `laraskel:demo` échouent sur une
table absente (par exemple `no such table: reference_foods`).

### Tests et qualité

```bash
composer test   # tests unitaires et fonctionnels
composer qa     # Pint + PHPStan + migrations + tests, à passer avant chaque commit
```

## Sauvegarder la base

```bash
read -rs MIAM_PASSWORD && export MIAM_PASSWORD   # saisie masquée ; facultatif
php artisan miam:sauvegarder-base
```

La base de **production** est copiée par SSH dans `sauvegardes/`, avec les réglages de
`deploy.hestia.env` et sans arrêter le site (`--locale` : celle de ce poste) :

- avec `MIAM_PASSWORD`, en `miam-production-<date>.sqlite.enc`, chiffrée (AES-256) : elle peut être commitée ;
- sans, en `miam-production-<date>.sqlite`, en clair : git l'ignore.

Le dépôt est public : choisissez un mot de passe long (16 caractères au moins) et gardez-le ailleurs.
Sans lui, la sauvegarde est perdue ; le changer ne protège pas les fichiers déjà publiés. Les photos
des repas ne sont pas comprises.

Pour déchiffrer, avec la même variable :

```bash
openssl enc -d -aes-256-cbc -pbkdf2 -iter 1000000 -md sha256 -pass env:MIAM_PASSWORD \
  -in sauvegardes/miam-production-<date>.sqlite.enc -out restauree.sqlite
```

Pour la restaurer sur ce poste, arrêtez l'application, mettez de côté `database/database.sqlite`, puis
remplacez-le par `restauree.sqlite`. En production, suivez
[Retrouver une base précédente](https://github.com/flub78/laraskel/blob/main/doc/users/deploiement-hestia.md#retrouver-une-base-précédente).

## Déploiement

Sur un serveur administré par Hestia, depuis ce dossier :

```bash
php artisan laraskel:deployer --verifier   # contrôler, sans rien modifier
php artisan laraskel:deployer              # installer, ou mettre à jour
```

Au premier lancement, la commande crée `deploy.hestia.env`, à compléter. Prérequis, DNS, mise à
jour et sauvegardes : [déployer sur un serveur Hestia](https://github.com/flub78/laraskel/blob/main/doc/users/deploiement-hestia.md).

Pour Miam :

- **PHP 8.4** au moins, et `DEPLOY_APP=miam` ;
- **assistant** : ajoutez à `deploy.hestia.env` les lignes `LARASKEL_LLM_FOURNISSEUR=anthropic`,
  `LARASKEL_LLM_MODELE=…` et `ANTHROPIC_API_KEY=…`. Sans elles, ses réponses sont simulées. Une fois en
  ligne, le modèle, les tarifs, les plafonds et les limites se règlent à l'écran
  ([administrer Miam](doc/users/comptes.md#pour-ladministrateur)) ;
- **vos données** : exportez-les de votre poste, puis importez-les en ligne
  ([import et export](doc/users/import.md)). Le profil, les objectifs, le journal et les photos ne
  sont pas compris.
