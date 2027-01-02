# Dialoguer avec l'assistant

L'assistant répond à vos questions sur votre suivi comme le ferait un diététicien :
il s'appuie sur des connaissances établies (métabolisme, apports de référence,
littérature sur la perte de poids), pas sur des régimes à la mode, et il vous dit
quand vos données ne suffisent pas pour conclure.

## Poser une question

Menu **Assistant** :

1. Écrivez votre question : « ma perte ralentit depuis deux semaines, que faut-il en
   penser ? », « que manger ce soir pour rester dans mon budget ? »…
2. Au besoin, joignez une photo (une assiette, une étiquette) : sur smartphone, **Prendre
   une photo** ouvre l'appareil photo et **Parcourir** la galerie.
3. **Envoyer**. Un indicateur tourne dans le bouton et un message signale que l'assistant
   prépare sa réponse, ce qui peut prendre une minute ou plus. La réponse s'affiche
   ensuite sous votre question ; posez la suivante, l'assistant tient compte de la
   conversation en cours.

**Nouvelle conversation** (en haut de la page) repart de zéro ; la précédente est gardée.

## Retrouver ou supprimer une conversation

Chaque conversation est gardée sur votre compte, avec pour titre votre première question. Dans
Miam, personne d'autre ne la voit, pas même l'administrateur.

- **Reprendre** : les 5 dernières sont proposées sous la question ; **Mes conversations** les
  montre toutes. Ouvrez-en une et posez la suite.
- **Renommer** : le crayon, dans **Mes conversations**.
- **Supprimer** : la corbeille pour une conversation, **Tout supprimer** pour toutes. C'est
  définitif. Les sauvegardes de la base faites sur le serveur avant la suppression peuvent encore
  la contenir, jusqu'à leur remplacement.
- Supprimer votre compte efface aussi vos conversations.

L'assistant ne se souvient pas d'une conversation à l'autre : pour qu'il tienne compte d'une
décision, notez-la dans votre [journal de suivi](journal.md).

## Ce que l'assistant sait de vous

À chaque question, il reçoit :

- votre profil (âge, sexe, taille, activité, contraintes médicales, allergies,
  préférences) ;
- votre objectif en vigueur et les précédents ;
- la tendance de votre poids sur 8 semaines, calculée par Miam, et vos 7 dernières pesées ;
- vos dernières [mensurations](mensurations.md) (tour de taille, masse grasse) et leur
  évolution sur 90 jours, sans leurs notes ;
- votre budget restant du jour et de la semaine, vos calories des 14 derniers jours, et
  vos 12 derniers repas avec leurs aliments ;
- vos moyennes de protéines, glucides, lipides et fibres sur 7 jours, avec la part estimée ;
- les 5 dernières entrées de votre [journal de suivi](journal.md) ;
- l'impact de vos [contextes](contexte.md), vos suspensions récentes, vos changements
  d'habitudes et votre [analyse des habitudes](habitudes.md).

Il ne reçoit ni vos données plus anciennes ni votre table de référence : pour qu'il en
tienne compte, citez-les dans votre question. Dans une longue conversation, il oublie les
premiers échanges.

L'administrateur peut modifier le nombre de pesées, de repas et de messages transmis ; ceux donnés
ici sont les valeurs par défaut.

Plus ces données sont à jour, plus ses réponses sont pertinentes.

## Ses limites

- Il ne pose pas de diagnostic et ne remplace pas un avis médical.
- Ses réponses sont produites par un modèle de langage : elles peuvent contenir des
  erreurs. Une mention le rappelle sous chaque réponse, et vous avertit si une réponse
  trop longue a été coupée : demandez alors la suite.
- La photo jointe est effacée dès que l'assistant a répondu : une conversation reprise indique
  seulement « Photo jointe ».
- S'il est indisponible (réseau, service, assistant non configuré sur le serveur), un
  message en donne la raison ; votre question et votre photo restent jointes pour
  réessayer.
- Le nombre de demandes à l'assistant est limité par minute et par jour ; au-delà, un
  message indique quand réessayer.
