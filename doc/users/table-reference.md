# Table de référence

La table de référence rassemble les aliments que vous avez déjà rencontrés, avec leurs
calories et leurs protéines :

- pour 100 g ou 100 ml ;
- par pièce ou portion (« 1 pot », « 1 part (~75 g) »…) ;
- ou les deux.

Elle sert à calculer les calories et les protéines d'un aliment quand vous détaillez un
[repas](repas.md).

Chaque compte a sa propre table. À la création du compte, elle est remplie avec près de
300 aliments courants. Ce sont des ordres de grandeur, pas des valeurs de table
nutritionnelle officielle, sauf les protéines d'une soixantaine d'aliments.

Une case de protéines vide veut dire « inconnues », pas zéro.

## Consulter la table

Menu **Alimentation → Table de référence**. La liste est triée par nom ; cliquez sur un
en-tête de colonne pour changer le tri. Tapez une partie du nom dans **Rechercher**. Le
filtre **Type de valeur** affiche les aliments pour 100 g ou ceux par portion.

Trois onglets choisissent les aliments affichés :

- **Les deux**, à l'ouverture de la page : vos aliments en bleu, ceux de la table officielle en
  violet ; l'origine est aussi écrite sous le nom ;
- **Ma table** : les vôtres ;
- **Table officielle** : ceux de la [table Ciqual](#chercher-dans-la-table-officielle), en lecture seule.

La recherche ne tient compte ni des accents, ni des majuscules, ni du pluriel, et l'ordre des mots
est libre : « crepes » trouve « Crêpe de froment ». Vos aliments viennent en premier, puis les
officiels, du plus proche au moins proche.

L'onglet **Table officielle** montre aussi les **glucides**, **lipides** et **fibres** pour 100 g, sur
une tablette ou un PC ; les deux autres onglets, seulement sur un très grand écran. « — » veut dire
« inconnu », pas zéro. Miam s'en sert pour [vos repas](repas.md#suivre-les-glucides-lipides-et-fibres).

## Corriger, ajouter ou supprimer un aliment

- **Modifier** sur la ligne : corrigez le nom ou les valeurs ;
- **Ajouter un aliment** : indiquez au moins une valeur (pour 100 g/100 ml, ou par
  portion). Pour une valeur par portion, précisez la portion (ex. : `1 pot`). Un aliment
  déjà présent est refusé : corrigez plutôt l'entrée existante ;
- **Supprimer** : l'aliment disparaît de la table ; les repas où il figurait gardent
  leurs calories.

## Scanner un produit

Le bouton **Scanner un produit** est ici et dans la [saisie d'un repas](repas.md#détailler-les-aliments).

1. Autorisez l'appareil photo si le navigateur le demande, et placez le code-barres dans le cadre. Un
   QR code convient s'il contient le numéro du produit ; celui qui mène à un site de marque, non.
   Sans appareil photo, tapez les chiffres imprimés sous les barres.
2. **Produit déjà scanné** : sa fiche s'ouvre ou, dans un repas, il s'ajoute à la liste.
3. **Produit nouveau** : Miam propose les valeurs d'Open Food Facts, base libre remplie par des
   bénévoles. Comparez-les à l'étiquette, corrigez, puis **Enregistrer dans ma table**. Si le produit n'y est
   pas, recopiez l'étiquette.
   Si l'aliment est déjà dans votre table, choisissez-le dans **C'est un aliment déjà dans ma table** :
   seul le code est ajouté.

Miam retient le code pour la prochaine fois. Pour corriger une erreur, **Modifier** l'aliment et retirez le code
dans **Codes-barres**. Miam n'envoie à Open Food Facts que le numéro du produit ; les images restent sur
votre appareil.

## Renseigner les glucides, lipides et fibres

Miam remplit ces valeurs quand un aliment officiel correspond sûrement au vôtre. Pour les autres :

- **d'après l'étiquette** : **Modifier**, puis la partie **Glucides, lipides et fibres**. Laissez vide ce
  que vous ne savez pas. Miam refuse un total de nutriments supérieur au poids de l'aliment ;
- **avec l'assistant** : **Proposer les valeurs manquantes**. Il propose 15 valeurs à la fois, en
  commençant par les aliments que vous mangez le plus. Ce sont des estimations : corrigez-les,
  décochez **Accepter** pour celles que vous refusez, puis **Enregistrer les aliments cochés**.
  Relancez pour continuer. Une valeur que vous avez déjà n'est jamais remplacée.

## Chercher dans la table officielle

Miam contient aussi la table Ciqual 2025 de l'Anses : calories, protéines, glucides, lipides et
fibres pour 100 g de 3 300 aliments. Vous ne pouvez pas la modifier, et vos propres valeurs priment.

- **Dans votre table** : **Ajouter un aliment** ou **Modifier**, puis cherchez dans **Remplir
  depuis la table officielle**. Les valeurs pour 100 g sont remplacées ; vérifiez, puis enregistrez ;
- **dans un repas** : voir [Détailler les aliments](repas.md#détailler-les-aliments).

Faites attention à la cuisson : 100 g de pâtes crues valent plus du double de 100 g de pâtes cuites.
Les produits de marque n'y sont pas : [scannez-les](#scanner-un-produit).

## Comment la table s'enrichit

Quand vous enregistrez un repas avec un aliment détaillé **et une quantité** (g, ml,
cuillère, pièce ou portion) :

- **aliment inconnu** : il est ajouté à la table, sans confirmation ;
- **aliment connu, valeur proche** (écart de 15 % au plus) : la table ne change pas ;
- **aliment connu, valeur nettement différente** (écart de plus de 15 %) : la valeur
  est ajustée à mi-chemin entre l'ancienne et la nouvelle. L'aliment n'est jamais
  dupliqué ;
- **aliment connu sans ce type de valeur** (par exemple une valeur pour 100 g, mais
  rien par pièce) : la valeur manquante est ajoutée.

Une quantité en cuillères (cc, cs) ne change jamais la valeur pour 100 g d'un aliment connu. Elle
complète ou ajuste sa valeur par portion, sauf si cette portion est autre chose (« 1 pot »).

Les protéines suivent les mêmes règles, quand l'aliment du repas les indique. Celles que Miam a
proposées d'après un aliment au nom proche ne sont pas ajoutées à la table.

Les noms sont reconnus sans tenir compte des majuscules ni des espaces en trop. Un
aliment saisi sans quantité ne modifie pas la table.

Quand vous corrigez un repas, seuls les aliments ajoutés ou modifiés comptent : corriger
la note ou l'heure ne change pas la table.

Une valeur invraisemblable n'est pas retenue : plus de 900 kcal pour 100 g ou 100 ml
(c'est la densité de l'huile) ou plus de 9 000 kcal par pièce ou portion, ou plus de 100 g de protéines pour 100 g. C'est presque
toujours une faute de frappe sur la quantité. Le repas est quand même enregistré, et un
message liste les aliments concernés : corrigez le repas si besoin.
