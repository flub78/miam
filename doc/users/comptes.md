# Comptes

Dans Miam, il n'y a pas d'inscription libre : c'est l'**administrateur** qui crée les
comptes. Chaque utilisateur ne voit que ses propres données ; l'administrateur non plus
n'a accès aux données de suivi de personne.

## Première connexion

1. L'administrateur crée votre compte : vous recevez un e-mail « Réinitialisation du
   mot de passe ».
2. Suivez le lien et choisissez votre mot de passe (8 caractères minimum).
3. Connectez-vous sur `/login` avec votre adresse e-mail : vous arrivez sur votre espace
   (`/app`).

Le lien expire au bout d'une heure. S'il a expiré, utilisez **Mot de passe oublié ?**
sur l'écran de connexion, ou demandez à l'administrateur de vous en renvoyer un.

## Mot de passe oublié

Sur l'écran de connexion, **Mot de passe oublié ?** puis saisissez votre adresse : un
lien vous est envoyé. Un second envoi n'est possible qu'après un court délai.

## « Ce compte est désactivé »

L'administrateur a suspendu votre compte. Contactez-le pour qu'il le réactive : vos
données sont conservées.

## Pour l'administrateur

Les comptes se gèrent dans le panel d'administration (`/admin` → **Utilisateurs**).

| Je veux… | Comment |
|---|---|
| Créer un compte | **Créer**, renseigner nom et e-mail, choisir le rôle **user**, laisser le mot de passe vide : un lien de définition est envoyé au titulaire. |
| Suspendre un accès | Action **Désactiver** sur la ligne ; **Activer** pour le rétablir (les comptes désactivés apparaissent avec le filtre de statut). |
| Renvoyer un lien de mot de passe | Action **Envoyer un lien de mot de passe**. |
| Vérifier l'envoi des e-mails | Menu **Test d'e-mail** : saisir destinataire, titre et corps, puis **Envoyer**. Le succès ou les messages d'erreur s'affichent sous le formulaire. « Aucun e-mail expédié » : la messagerie n'est pas réglée (variables `MAIL_*` du `.env`). |
| Régler l'assistant | Menu **Configuration**, onglet **Assistant LLM** : modèle, tarifs, plafonds de dépense, limites, données transmises. Le changement s'applique à la demande suivante ; **Journal des changements** montre qui a modifié quoi. |
| Suivre le coût de l'assistant | Menu **Assistant LLM → Coûts**. Des appels « sans tarif » : **Tarifs et plafonds**, puis ajoutez le prix du modèle. Les appels passés restent non chiffrés. |
| Créer le premier administrateur | `php artisan laraskel-users:creer-admin vous@example.com --name="Vous"` (un lien de définition du mot de passe est envoyé). |

Le rôle **user** suffit pour utiliser Miam ; **admin** donne en plus l'accès au panel
d'administration.
