# Enregistrer un repas par photo

L'assistant estime un repas à partir de photos, d'une description, ou
des deux. Vous vérifiez et corrigez son estimation, puis vous enregistrez le repas en
une seule fois.

## Depuis le smartphone, au moment du repas

1. **Alimentation → Repas → Nouveau repas**.
2. Dans **Description et photos**, touchez **Prendre une photo** pour ouvrir
   l'appareil photo, ou **Parcourir** pour choisir une photo de la galerie. Ajoutez au besoin une description
   (« sauce à part », « demi-portion de frites ») : elle aide l'assistant.
3. Touchez **Estimer avec l'assistant**. Après quelques secondes, la liste des
   **Aliments** se remplit : nom, quantité, unité, calories, protéines, glucides, lipides et
   fibres de chacun, et les totaux.
   Un message indique ce qui rend l'estimation incertaine.
4. Lisez le **budget restant ce jour-là** sous le total. Si le repas vous fait
   dépasser, retirez un aliment (icône de corbeille) : le total et le budget se
   recalculent.
5. Corrigez ce qui est faux : un aliment mal reconnu (renommez-le et revoyez ses
   calories), une quantité (les calories et les protéines suivent) ou des calories mal jugées. Si
   l'estimation est **incomplète**, saisissez les calories des aliments signalés.
6. Choisissez le **Moment** et, au besoin, le **Contexte** (`repas amis`…), puis
   **Créer**.

Le repas apparaît dans la liste, et les graphiques de calories et le budget de la
semaine en tiennent compte. Les aliments avec une quantité en g, ml, cuillère, pièce ou portion
enrichissent votre [table de référence](table-reference.md).

## Photographier chaque plat

Prenez une photo pour l'entrée, une pour le plat, une pour le dessert (6 au plus). Vous pouvez
toutes les prendre puis toucher une fois **Estimer avec l'assistant**, ou estimer après chacune :
les aliments d'une nouvelle photo **s'ajoutent** aux précédents, que vos corrections aient déjà
été faites ou non. Une photo déjà estimée ne l'est pas une seconde fois.

Pour ajouter le dessert à un repas déjà enregistré, touchez **Modifier** sur sa carte et procédez
de même.

Une photo ratée ? Supprimez-la : ses aliments sont retirés avec elle. Le nom de chaque aliment
est suivi du numéro de sa photo.

## Corriger en discutant avec l'assistant

Sous les aliments, dans **Corriger avec l'assistant**, écrivez ce qui ne va pas, puis touchez
**Envoyer à l'assistant** :

- « ce n'est pas du poulet mais de la dinde » ;
- « j'ai laissé la moitié du riz » ;
- « il manque une cuillère à soupe d'huile » ;
- « la part de tarte faisait 300 kcal » ;
- « ce pain contient 8 g de fibres pour 100 g ».

L'assistant répond et Miam affiche chaque aliment ajouté, modifié ou retiré ; les totaux et le
budget suivent. Une valeur que vous donnez prime sur les tables. Vous pouvez poursuivre
l'échange, poser une simple question, ou corriger à la main. Rien n'est enregistré avant
**Créer** ou **Enregistrer** ; la discussion, elle, disparaît quand vous quittez la page.

## Ce que l'assistant sait de vous

L'assistant reçoit les photos, la description, les aliments déjà dans le repas et les noms des aliments de votre
[table de référence](table-reference.md). Quand il en reconnaît un, Miam calcule les
calories et les protéines avec vos valeurs : corriger la table améliore donc les estimations suivantes.
Avec une description seule, nommez l'aliment comme dans la table (« riz basmati ») pour
qu'il soit reconnu.

Pour un aliment absent de votre table, Miam prend les valeurs de la
[table officielle](table-reference.md#chercher-dans-la-table-officielle) quand un aliment
y correspond par son nom et ses valeurs. Le message d'estimation indique lequel : vérifiez que c'est le
bon. En cas de doute (morceau de viande non précisé, par exemple), Miam garde l'estimation de
l'assistant.

## Quand l'assistant ne répond pas

Si l'assistant est indisponible (pas de réseau, service en panne, assistant non
configuré sur le serveur), un message **Estimation impossible** en donne la raison.
Rien n'est perdu : saisissez les aliments ou le total vous-même (voir
[Repas](repas.md)) et enregistrez. L'estimation n'est pas refaite plus tard
automatiquement.

L'estimation est produite par un modèle de langage : elle peut se tromper, vérifiez-la
avant d'enregistrer.
