# Enregistrer un repas par photo

L'assistant estime un repas à partir d'une photo de l'assiette, d'une description, ou
des deux. Vous vérifiez et corrigez son estimation, puis vous enregistrez le repas en
une seule fois.

## Depuis le smartphone, au moment du repas

1. **Alimentation → Repas → Nouveau repas**.
2. Dans **Description et photo**, touchez **Prendre une photo** pour ouvrir
   l'appareil photo, ou **Parcourir** pour choisir une photo de la galerie. Ajoutez au besoin une description
   (« sauce à part », « demi-portion de frites ») : elle aide l'assistant.
3. Touchez **Estimer avec l'assistant**. Après quelques secondes, la liste des
   **Aliments** se remplit : nom, quantité, unité, calories et protéines de chacun, et les totaux.
   Un message indique ce qui rend l'estimation incertaine.
4. Lisez le **budget restant ce jour-là** sous le total. Si le repas vous fait
   dépasser, retirez un aliment (icône de corbeille) : le total et le budget se
   recalculent.
5. Corrigez ce qui est faux : un aliment mal reconnu (renommez-le et revoyez ses
   calories), une quantité (les calories suivent) ou des calories mal jugées. Si
   l'estimation est **incomplète**, saisissez les calories des aliments signalés.
6. Choisissez le **Moment** et, au besoin, le **Contexte** (`repas amis`…), puis
   **Créer**.

Le repas apparaît dans la liste, et les graphiques de calories et le budget de la
semaine en tiennent compte. Les aliments avec une quantité en g, ml, cuillère, pièce ou portion
enrichissent votre [table de référence](table-reference.md).

## Ce que l'assistant sait de vous

L'assistant reçoit la photo, la description et les noms des aliments de votre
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
