# Objectifs et budget calorique

Menu **Suivi → Objectifs**.

## Lire le budget calculé

Sous votre poids cible et votre rythme visé, Miam calcule un budget calorique quotidien à partir de
votre profil et de votre dernière pesée (à défaut, du poids de départ du profil) :

| Ligne | Calcul |
|---|---|
| Métabolisme de base | formule de Mifflin-St Jeor : poids, taille, âge, sexe |
| Maintenance estimée | métabolisme de base × facteur de votre niveau d'activité |
| Déficit | rythme visé (kg/semaine) × 7 700 kcal ÷ 7 jours |
| Budget calculé | maintenance − déficit, arrondi à 10 kcal |

Le budget calculé ne descend jamais sous **1 200 kcal** (femme) ou **1 500 kcal**
(homme) : la mention « relevé au minimum conseillé » l'indique.

C'est une **estimation de départ** : les [bilans](bilan.md) l'ajustent sur votre évolution
réelle. Si vous y avez retenu une maintenance observée, elle remplace l'estimation ;
**Revenir à l'estimation théorique** l'annule.

Si le calcul est impossible, un message dit quoi compléter : date de naissance, taille,
sexe et niveau d'activité dans **Mon profil**, et au moins une pesée (ou le poids de
départ).

## Fixer ou changer son objectif

1. **Votre but** : saisissez le **poids cible** et le **rythme visé** (0 pour maintenir son
   poids, 1,5 kg/semaine au plus). Le budget calculé, juste dessous, suit le rythme.
2. **Vos valeurs quotidiennes** : **Utiliser le budget calculé** le reporte dans le champ ;
   vous pouvez aussi saisir le vôtre ou [demander conseil](#demander-conseil-à-lassistant).
3. Au besoin, fixez des **objectifs à deux niveaux** (voir ci-dessous).
4. **Enregistrer l'objectif**.

La notification affiche une **date cible indicative** : la date où le poids cible serait
atteint au rythme visé. Elle n'est pas contractuelle.

## Viser mieux que la limite

Deux couples de valeurs, tous facultatifs sauf le budget, et toujours choisis par vous :

| | À respecter | Ce que vous visez |
|---|---|---|
| Calories | **Budget** : plafond, par exemple 2 100 kcal | **Calories visées**, par exemple 1 900 kcal |
| Protéines | **Protéines minimum**, par exemple 100 g | **Apport protéique cible**, par exemple 120 g |

Manquer ce que vous visez n'est pas un échec : Miam ne signale que le dépassement du budget
ou une moyenne sous le minimum. Les protéines se jugent sur la moyenne de 7 jours, jamais
sur une journée.

## Demander conseil à l'assistant

1. Saisissez votre poids cible. Laissez le rythme visé **vide** si vous voulez que l'assistant en
   propose un ; sinon, il respecte le vôtre.
2. **Demander conseil à l'assistant**. Il s'appuie sur votre profil, vos pesées et vos repas.
3. Ses valeurs remplissent les champs et ses raisons s'affichent au-dessus. Modifiez ce que vous
   voulez, ou **Revenir à mes valeurs** pour retrouver votre saisie.
4. **Enregistrer l'objectif**. Rien n'est enregistré avant.

## Consulter l'historique

Chaque enregistrement crée un nouvel objectif, en vigueur à partir de la date choisie ;
les précédents restent dans le tableau **Historique des objectifs**, le plus récent en
premier. Un objectif enregistré ne se modifie pas : pour changer, enregistrez-en un
nouveau.

## Supprimer un objectif

Dans l'historique, la corbeille au bout de la ligne voulue. La confirmation dit ce qui change :

- si c'est l'objectif en vigueur, le précédent reprend ; si c'est le seul, Miam n'affiche plus de
  budget jusqu'au prochain ;
- les jours passés qui en dépendaient sont comparés à l'objectif d'avant, ou à aucun.

La suppression est définitive.
