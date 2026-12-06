# miam

Application de suivi de poids et de calories, utilisable sur PC et smartphone, bâtie
sur [Laraskel](https://github.com/flub78/laraskel). Voir le
[PRD](doc/prds/suivi-poids-calories.md) et la
[documentation utilisateur](doc/users/README.md).

## Lancer le projet en local

### Prérequis

- PHP ≥ 8.3 avec les extensions habituelles de Laravel (dont `pdo_sqlite`), Composer,
  Node.js et npm ;
- le dépôt **laraskel cloné à côté de miam** : miam consomme les packages Laraskel en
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

Pour disposer de comptes et de données d'exemple, lancer plutôt
`php artisan laraskel:demo`, qui liste ensuite les pages à visiter.

### Démarrer

```bash
composer dev
```

Lance le serveur, la file d'attente, les logs et Vite (rechargement à chaud).
L'application répond sur <http://localhost:8000> :

- `/app` — l'application ;
- `/admin` — le panel d'administration (comptes, table de référence…).

### Tests et qualité

```bash
composer test   # tests unitaires et fonctionnels
composer qa     # Pint + PHPStan + tests, à passer avant chaque commit
```

## Déploiement

Le déploiement s'appuie sur le mécanisme automatisé de Laraskel :
[procédure de déploiement](https://github.com/flub78/laraskel/blob/main/doc/users/deploiement-automatise.md).

> Seule la cible « poste local » y est disponible pour l'instant ; les cibles distantes
> (Oracle Cloud, Ionos) sont en cours de développement
> ([plan](https://github.com/flub78/laraskel/blob/main/doc/plans/deploiement-automatise.md)).
