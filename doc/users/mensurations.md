# Mensurations

## Saisir son tour de taille

Menu **Suivi → Mensurations → Nouvelle mesure** :

- **Mesure** : *Tour de taille* par défaut, ou *Masse grasse* ;
- **Date** : aujourd'hui par défaut ; une date passée est acceptée, pas une date future ;
- **Tour de taille** (cm, de 40 à 250) ou **Masse grasse** (%, de 1 à 80) ;
- facultatif : une note.

Pour des mesures comparables : debout, à la fin d'une expiration normale, à mi-distance entre
le bas des côtes et le haut de la hanche. Une mesure toutes les 2 à 3 semaines suffit.

Si votre balance donne la masse grasse avec le poids, vous pouvez la saisir dans la
[pesée](pesees.md) : ne la saisissez pas aux deux endroits, l'export la compterait deux fois.

L'assistant connaît votre dernière mesure de chaque type et son évolution sur 90 jours.

## Lire la courbe du tour de taille

La courbe **Tour de taille / taille**, au-dessus de la liste et sur le tableau de bord, divise
votre tour de taille par votre taille :

| Rapport | Zone |
|---|---|
| moins de 0,5 | sain |
| de 0,5 à 0,6 | risque accru |
| 0,6 ou plus | risque élevé |

La ligne en pointillés est le repère 0,5 : un tour de taille inférieur à la moitié de la
taille. Survolez ou touchez un point pour lire la mesure en centimètres. Il faut avoir renseigné sa taille dans **Mon profil**. Un point gris est une mesure
faite pendant une [suspension](suspension.md).

## Lire la courbe de masse grasse

La courbe **Masse grasse** réunit les mesures saisies ici et celles saisies avec une pesée,
qui se corrigent dans **Pesées**.
Pour un homme, elle s'affiche sur ces zones :

| Masse grasse | Zone |
|---|---|
| moins de 10 % | athlétique |
| de 10 à 20 % | normale |
| de 20 à 25 % | limite |
| de 25 à 30 % | élevée |
| 30 % ou plus | obésité |

La ligne en pointillés est la limite haute de la zone normale (20 %). Ces zones sont celles
d'un homme adulte (Gallagher et al., AJCN 2000 ; ACE) : si votre profil indique « Femme » ou ne
précise pas le sexe, la courbe s'affiche sans zones ni repère.

## Reprendre un historique

Importez `waist.csv` et `bodyfat.csv` : voir [Import et export](import.md).
