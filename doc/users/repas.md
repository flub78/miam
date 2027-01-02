# Repas

## Enregistrer un repas

Bouton **Repas** en haut du tableau de bord, ou menu **Alimentation → Repas → Nouveau repas** :

- **Date et heure** : maintenant par défaut ; un repas passé est accepté (repas oublié),
  pas un repas futur ;
- **Moment** : proposé selon l'heure (petit-déjeuner, déjeuner, goûter, dîner).
  Choisissez dans la liste (collation, apéro, dessert…) ou tapez un autre moment ;
- **Contexte** (facultatif) : un mot-clé libre qui regroupe des repas d'un même
  contexte social, par exemple `repas amis`, `restaurant`, `club marche`. Les contextes
  déjà utilisés sont proposés ; saisi avec d'autres majuscules ou espaces (`Repas  AMIS`),
  un contexte existant garde son orthographe. Voir [Contextes](contexte.md) ;
- **Calories du repas** : votre estimation globale, ou la somme des aliments si vous
  les détaillez ;
- **Protéines du repas** (facultatif) : en grammes, votre estimation ou la somme des aliments
  si vous les détaillez. Sans elles, Miam les
  [estime](#si-les-protéines-dun-repas-manquent) quand il le peut.

Le formulaire affiche le **budget restant ce jour-là** et ce qu'il restera après ce
repas (ou le dépassement) : de quoi décider de retirer ou d'ajouter un aliment avant
d'enregistrer. Il faut avoir fixé un [objectif](objectifs.md).

Les boutons d'enregistrement et d'annulation restent visibles en bas de l'écran pendant que vous
remplissez le formulaire.

Une fois le repas enregistré, vous revenez au tableau de bord, à jour. Il en va de même après la
correction d'un repas existant.

## Détailler les aliments

Facultatif. Dans **Aliments → Ajouter un aliment**, pour chaque aliment : son nom, la
quantité, l'unité (g, ml, cc, cs, pièce, portion), les calories et les protéines.

- Un aliment de votre [table de référence](table-reference.md) est proposé pendant la
  saisie : avec une quantité, ses calories et ses protéines sont calculées pour vous ;
- s'il n'y est connu que **par portion**, l'unité passe d'elle-même de `g` à `portion` (ou à `cs`,
  `cc`), sauf si vous avez déjà indiqué la quantité. Quand l'unité choisie ne permet pas de calculer
  les calories, un message sous le champ vous dit quoi changer ;
- **changer la quantité** recalcule les calories et les protéines en proportion, même si vous les
  aviez tapées, et même dans un repas déjà enregistré ;
- **changer l'unité** les recalcule aussi, sans modifier la quantité : 2 cs devenues 2 cc comptent
  trois fois moins. Entre g, ml, cc et cs, Miam convertit, même les valeurs que vous avez tapées.
  Vers ou depuis une pièce ou une portion, il prend la valeur de votre table et remplace celle que
  vous aviez tapée. S'il n'en connaît pas, il garde les valeurs affichées et vous le signale sous le
  champ : indiquez la nouvelle quantité, à laquelle elles s'appliqueront, ou corrigez-les ;
- **revenir à la valeur par défaut** : videz le champ des calories ou des protéines. Miam y remet la
  valeur de l'assistant ou de la table officielle si l'aliment vient d'en être tiré, sinon celle de
  votre table. S'il n'en connaît aucune, le champ reste vide ;
- **en cuillères** : `cc` pour une cuillère à café (5 ml), `cs` pour une cuillère à soupe (15 ml),
  rases. Miam prend la valeur par cuillère de votre table si elle y est (« 1 cs »), sinon la calcule
  d'après la valeur pour 100 g en comptant 1 g par ml. C'est trop pour une poudre légère (cacao,
  farine) : corrigez alors les calories, Miam s'en souviendra ;
- si le nom n'est pas dans votre table, les protéines viennent de l'aliment au nom le plus proche,
  dans votre table puis dans la table officielle. Il est indiqué sous le champ : corrigez s'il ne
  convient pas. Les calories, elles, restent à saisir ;
- pour un produit emballé, **Scanner un produit** : visez le code-barres, puis indiquez la quantité
  (voir [Scanner un produit](table-reference.md#scanner-un-produit)) ;
- pour un autre aliment, **Ajouter depuis la table officielle** : cherchez-le, indiquez la
  quantité en grammes, et Miam remplit la ligne ;
- le total du repas suit la somme des aliments et ne se modifie plus à la main :
  corrigez les calories des aliments pour le changer ;
- les protéines font de même si tous les aliments ont les leurs. Sinon, Miam nomme ceux qui
  manquent : complétez-les, ou saisissez le total ;
- un aliment saisi avec une quantité précise enrichit votre table de référence (voir
  [Comment la table s'enrichit](table-reference.md#comment-la-table-senrichit)).

Pour faire estimer le repas par l'assistant à partir de photos ou d'une description,
voir [Repas par photo](repas-photo.md).

## Suivre les glucides, lipides et fibres

Rien à saisir : Miam les calcule d'après la quantité de chaque aliment et les affiche sous lui, puis
en total dans **Total** et sur la carte du repas. Ils viennent de votre table, sinon de l'aliment au
nom le plus proche (il est alors cité), sinon de l'estimation de l'assistant.

- « ≥ » devant un total : un aliment au moins n'a pas cette valeur. Miam le nomme et ne le compte pas
  pour zéro ;
- **corriger une valeur** : modifiez l'aliment dans votre [table de référence](table-reference.md), ou
  dites-le à l'assistant (« l'étiquette indique 8 g de fibres pour 100 g ») ;
- **un ancien repas** n'a pas ces valeurs. Elles se calculent si vous corrigez la quantité, l'unité ou
  le nom d'un aliment.

## Si les protéines d'un repas manquent

Miam les estime d'après les aliments du repas ou, s'il n'est pas détaillé, d'après sa description,
avec votre [table de référence](table-reference.md) puis la table officielle. L'encart
**Protéines** et le bilan disent alors qu'une part est estimée. Le repas lui-même n'est pas modifié,
et une valeur que vous notez prime toujours.

Pour une bonne estimation, écrivez les quantités et séparez les aliments par des virgules :
« pain complet 60g, beurre 10g, œufs au plat (2) ». Sans quantités, ou si trop peu d'aliments sont
reconnus, le repas reste sans protéines et son jour ne compte pas dans la moyenne : corrigez le repas.

## Ajouter ou retirer des photos

Dans **Description et photos**, déposez jusqu'à 6 photos (5 Mo au plus chacune ; celles que vous choisissez ou prenez sont
réduites automatiquement) ou, sur
smartphone, touchez **Prendre une photo** autant de fois que nécessaire. Elles ne sont visibles
que de vous.

- **Retirer une photo et ses aliments** : supprimez-la dans le formulaire du repas. Les aliments
  que l'assistant y avait reconnus (« Photo 2 » sous leur nom) partent avec elle ; les autres
  restent. Le repas ne change que lorsque vous l'enregistrez.
- **Retirer les photos en gardant les aliments** : **Retirer les photos** sur la carte du repas
  (icône d'image sur smartphone).

Les repas enregistrés avant l'arrivée des photos multiples ne savent pas de quelle photo viennent
leurs aliments : supprimer leur photo ne retire aucun aliment.

## Corriger ou supprimer un repas

Le **dernier repas** en date est rappelé en haut du tableau de bord : **Modifier** l'ouvre.

Pour les autres, dans la liste, **Modifier** ou **Supprimer** sur la carte du repas (icônes sur
smartphone). Supprimer un repas efface aussi ses photos.

## Lire son budget

En haut de la page **Repas** et sur le **Tableau de bord** :

- **Budget calorique** :
  - ce qu'il reste aujourd'hui ;
  - ce qu'il reste sur la semaine en cours (du lundi au dimanche, somme des budgets de chaque jour) ;
  - l'écart au budget cumulé depuis lundi. Un écart ponctuel se lit ainsi dans la
    semaine plutôt que dans la seule journée ;
  - si vous avez fixé des [calories visées](objectifs.md#viser-mieux-que-la-limite), la moyenne
    des jours passés de la semaine ;
- **Calories par jour** : une barre par jour, verte au budget ou en dessous, de plus
  en plus rouge en approchant de votre dépense de maintenance. Deux lignes en
  pointillés marquent le budget et la maintenance. Celle-ci est estimée d'après votre
  profil et votre poids actuel. Avec des calories visées, une troisième ligne les marque et
  les barres entre elles et le budget sont vert clair.

Sur le **Tableau de bord** seulement :

- **Aujourd'hui** : l'anneau se remplit avec vos repas ; au centre, ce qu'il reste ou le
  dépassement, puis les protéines du jour. Un trait marque vos calories visées.
  Si vous avez un objectif de protéines, un second anneau, violet, à l'intérieur, se remplit
  jusqu'à votre cible (ou votre minimum, si vous n'avez fixé que lui) ; un trait y marque votre
  minimum. Incomplet, il n'indique pas un échec : seule la moyenne compte ;
- **Protéines**, si vous avez un objectif : le total du jour et la moyenne des 7 derniers jours
  terminés, avec la mention « Objectif atteint » ou « Sous votre minimum », et ce qui est estimé ;
- **Nutriments d'aujourd'hui** : le total du jour des fibres, protéines, glucides et lipides, et leur
  moyenne sur les 7 derniers jours terminés. Ce ne sont pas des objectifs : aucun jugement n'est porté.
  - « ≈ » : une partie est estimée, d'après la description d'un repas non détaillé ou d'un aliment
    sans valeur ;
  - « ≥ » : un minimum, car des valeurs manquent ; « Inconnu » : aucune n'est connue. Les fibres y
    sont plus souvent que le reste, car Miam ne les devine pas pour un aliment qu'il ne reconnaît pas ;
  - la moyenne n'apparaît qu'à partir de 4 jours complets. Pour y arriver plus vite, détaillez vos
    repas et [complétez votre table](table-reference.md#renseigner-les-glucides-lipides-et-fibres) ;
- **Calories de la semaine** : une ligne par jour depuis lundi, découpée par moment de repas.

La liste des repas est groupée par jour, le plus récent en premier, avec le total du
jour. Chaque repas est une carte ; sa barre blanche montre la part du budget du jour qu'il
a prise. La couleur suit le moment : corail pour le petit-déjeuner, violet pour le déjeuner,
ambre pour les en-cas et desserts, bleu pour le dîner, gris pour un moment que vous avez
inventé. La liste se filtre par contexte et par moment.
