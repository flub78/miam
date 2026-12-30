# Mensurations

## Saisir son tour de taille

Bouton **Mensuration** en haut du tableau de bord, ou menu **Suivi → Mensurations → Nouvelle
mesure** :

- **Mesure** : *Tour de taille* par défaut, ou *Masse grasse* ;
- **Date** : aujourd'hui par défaut ; une date passée est acceptée, pas une date future ;
- **Tour de taille** (cm, de 40 à 250) ou **Masse grasse** (%, de 1 à 80) ;
- facultatif : une note.

Une fois la mesure enregistrée, vous revenez au tableau de bord, à jour. Il en va de même après
la correction d'une mesure existante.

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
Elle s'affiche sur des zones qui dépendent du sexe et de l'âge indiqués dans **Mon profil** :

| Profil | Basse | Normale | Élevée | Obésité |
|---|---|---|---|---|
| Femme, 20 à 39 ans | moins de 21 % | 21 à 33 % | 33 à 39 % | 39 % ou plus |
| Femme, 40 à 59 ans | moins de 23 % | 23 à 34 % | 34 à 40 % | 40 % ou plus |
| Femme, 60 ans et plus | moins de 24 % | 24 à 36 % | 36 à 42 % | 42 % ou plus |
| Homme, 20 à 39 ans | moins de 8 % | 8 à 20 % | 20 à 25 % | 25 % ou plus |
| Homme, 40 à 59 ans | moins de 11 % | 11 à 22 % | 22 à 28 % | 28 % ou plus |
| Homme, 60 ans et plus | moins de 13 % | 13 à 25 % | 25 à 30 % | 30 % ou plus |

La ligne en pointillés est la limite haute de la zone normale. Toute la courbe utilise votre
âge actuel : les zones changent donc à 40 et à 60 ans, y compris sous les mesures passées.
Si votre profil ne précise pas le sexe, ou avant 20 ans, la courbe s'affiche sans zones ni repère.

Ces zones sont des repères, pas un diagnostic : il n'existe pas de norme unique. Source :
Gallagher et al., AJCN 2000 (étude jusqu'à 79 ans).

## Reprendre un historique

Importez `waist.csv` et `bodyfat.csv` : voir [Import et export](import.md).
