# Revue de la PR #20 — Table officielle Ciqual 2025

Branche `feat/ciqual`, commit `34fba79`, revue du 2026-12-27. Vérifications : lecture du diff,
CI verte, correspondance essayée sur une soixantaine de libellés courants et sur la table
initiale, tests temporaires du formulaire (supprimés).

L'ajout depuis la table officielle fonctionne, sur un repas nouveau comme sur un repas existant,
et les 50 protéines remplacées sont cohérentes. Le défaut à corriger avant la fusion est la
correspondance automatique, qui se dit sûre et ne l'est pas toujours.

## Problèmes

### Importants

**1. Des correspondances fausses ou arbitraires sont présentées comme officielles.**
`app/Services/Ciqual.php`, `correspondance()`. Constaté :

| Libellé (kcal estimées) | Aliment retenu | Problème |
|---|---|---|
| Blanc de poulet (120) | Poulet blanc, viande et peau crues | une race, crue ; protéines 20,8 g au lieu des 27 g estimés |
| Bœuf (200) | Boeuf, collier cru | un morceau parmi des dizaines, cru |
| Amandes (600) | Amande, grillée, salée | précisions absentes du libellé |
| Tomate (18) | Tomate, chair et peau, cuite | cuite, alors que rien ne le dit |

Les calories concordent, mais elles ne suffisent pas à départager : les protéines des candidats
diffèrent. Trois causes : l'ordre des mots est ignoré ; un aliment cru ou cuit est accepté sans
que le libellé le précise ; un seul candidat est retenu même si d'autres conviennent autant.
Correction : comparer aussi les protéines estimées par le modèle, déjà disponibles, et renoncer
quand les candidats restants divergent.

**2. L'erreur devient permanente.** À l'enregistrement du repas, la valeur entre dans la table de
l'utilisateur (FR-23), qui prime ensuite sur tout. Constaté : « Blanc de poulet » y est inscrit avec
122 kcal et 20,8 g. Ce comportement existe aussi pour une estimation du modèle, mais ici le
message annonce une valeur officielle, donc peu de gens la vérifieront. Corriger le point 1
suffit en grande partie.

**3. Sans accent, « pates cuites » ne trouve pas les pâtes en tête.** `chercher()`. Les premiers
résultats sont des pâtes brisées, sablées et à pizza. C'est la frappe habituelle sur un téléphone.
Le classement compare le début du nom sans retirer les accents. Correction : comparer les deux
sans accents, en gardant la marque du pluriel (« pates » → « Pâtes »).

### Mineurs

**4. Les pourcentages sont ignorés.** Les chiffres sont retirés des mots : « yaourt 0% » propose
d'abord un yaourt aux fruits et un yaourt à la grecque, et « 5 % » ne départage pas les steaks hachés.

**5. Classement discutable de certains aliments courants.** « Œuf » propose d'abord l'œuf en poudre ;
« lait », un lait enrichi en vitamines ; « huile d'olive », une huile combinée. Les
transformations devraient aussi reculer dans la recherche.

**6. L'extrait ne peut pas être régénéré.** Le script qui produit `ciqual_2025.csv` n'est pas dans le
dépôt. Une prochaine version de Ciqual obligerait à le réécrire. À ajouter, ou décrire les
étapes dans la note de conception.

**7. Attribution incomplète dans l'application.** La licence CC BY 4.0 demande la source, un lien
vers la licence et la mention des modifications. L'écran ne cite que la source ; le reste n'est
que dans le code et la conception.

**8. Une table illisible bloque l'estimation.** `Ciqual` lève une `RuntimeException`, que le
formulaire n'intercepte pas (il ne traite qu'`EchecLlm`) : page d'erreur après un appel au modèle
déjà payé. Peu probable, le fichier étant versionné ; signaler l'erreur dans le journal et garder
l'estimation suffirait.

**9. « Valeurs officielles » même si seules les protéines le sont.** Quand l'utilisateur a ses propres
calories, le message ne fait pas la différence.

**10. Noms tronqués à 150 caractères.** 10 noms dépassent, et deux deviennent identiques
(« Spécialité de fruits… ») : le second reprendrait les valeurs apprises pour le premier.

### Tests et documentation

**11. Les cas faux du point 1 ne sont pas testés**, ni l'ajout à un repas existant (il
fonctionne, vérifié à la main), ni la recherche sans accents de « pates ».

**12. La documentation promet trop.** `doc/users/repas-photo.md` et le PRD (FR-71) parlent d'une
correspondance « sûre ». À revoir selon la correction du point 1.

## Vérifié, sans défaut

- Durée et mémoire : lecture 30 ms, recherche 1,3 ms, 4 Mo.
- Pas de code Ciqual en double ; valeurs dans les bornes des formulaires.
- Quantité excessive (9 000 g) : refusée avec un message.
- Migration : corrections de l'utilisateur gardées ; retour arrière exécuté sans erreur.
- Beaucoup d'aliments restent sans correspondance (beurre, avocat, huile d'olive…) : c'est voulu, l'estimation
  du modèle est gardée.

## Suivi

Les douze points sont corrigés. Restent sans correspondance, par prudence : « poulet rôti », « bœuf »,
« saumon » et les autres noms qui recouvrent plusieurs morceaux ou cuissons.

- [x] 1. Correspondance : protéines estimées prises en compte, renoncement si les candidats divergent
- [x] 2. Erreur apprise par la table (suit le point 1)
- [x] 3. Recherche sans accents (« pates cuites »)
- [x] 11. Tests des cas ci-dessus
- [x] 12. Documentation accordée au comportement
- [x] 4. Pourcentages dans la recherche et la correspondance
- [x] 5. Classement : poudres, enrichis et mélanges après l'aliment simple
- [x] 8. Table illisible : garder l'estimation et journaliser
- [x] 7. Attribution complète à l'écran
- [x] 6. Script d'extraction versionné, ou étapes décrites
- [x] 9. Message : préciser ce qui est officiel
- [x] 10. Noms tronqués identiques
