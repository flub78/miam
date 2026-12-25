# Revue — PR #6 : schémas et menus compatibles avec un vrai fournisseur

- **Branche** : `fix/schemas-anthropic` (commit `180fe55`)
- **Date** : 2026-12-25
- **Périmètre** : `EstimationRepas`, `PropositionMenu`, gabarit `proposition-menu`,
  `SchemasAssistantTest`, plan. Les constats s'appuient aussi sur les échanges réels du
  2026-12-16 journalisés dans `llm_echanges` et sur un test jetable, supprimé depuis.

## Verdict

La correction des schémas est juste, testée et nécessaire : sans elle, Anthropic refuse
l'estimation. Rien ne bloque la fusion (après la PR laraskel #21). Le journal de l'essai réel
montre toutefois deux problèmes de plafond à traiter : le coaching est coupé (point 1) et le
nouveau plafond des menus dépasse ce que le délai d'attente permet (point 2).

## Problèmes relevés

### 1. Les réponses du coaching sont coupées — moyen (confirmé, préexistant)

Les deux appels réels du coaching ont produit **exactement 1 024 jetons**, le plafond par
défaut de la brique : les deux réponses ont donc été tronquées. Le plan coche pourtant le
coaching comme vérifié. Avec la PR laraskel #21, l'utilisateur est averti (« Réponse
incomplète »), mais il le serait presque à chaque question.

Correction proposée : fixer `->jetonsMax()` dans `Coaching`, comme pour les menus (par
exemple 4 000). Les consignes demandent déjà une réponse concise, ce qui n'a pas suffi.

### 2. Le plafond de 16 000 jetons est hors d'atteinte en 60 secondes — moyen (introduit)

Mesuré sur le menu réel réussi : 6 915 jetons en 46,6 s, soit environ 150 jetons par seconde.
Le délai par défaut (`LARASKEL_LLM_DELAI`, 60 s) est donc atteint vers 9 000 jetons ; il en
faudrait environ 110 pour 16 000. Le menu réel n'avait que 13 s de marge.

Un menu plus long, ou un fournisseur plus lent, échoue donc par dépassement du délai, avec
un message technique au lieu du message de troncature. L'appel peut être facturé sans que ses
jetons soient journalisés.

Correction proposée : porter le délai à 120 s pour Miam (`.env.example` et documentation), en
vérifiant que le serveur web accepte cette durée, ou ajouter un délai par cas d'usage dans la
brique, sur le modèle de `jetonsMax()`. À terme, passer la proposition en file d'attente.

### 3. Un menu très incomplet remplace le menu existant — moyen (préexistant)

`depuisDonnees()` n'échoue que si **aucun** repas n'est exploitable. Une réponse d'un seul
repas valide efface les repas déjà prévus et s'annonce « Menu proposé ». Les repas ignorés
(jour hors 1–7, description vide) ne sont pas signalés, contrairement à la règle « jamais
d'échec silencieux ». Sans bornes dans le schéma, rien n'empêche plus le modèle de renvoyer
un jour invalide.

Correction proposée : refuser une proposition qui ne couvre pas les 7 jours, en gardant le
menu existant, ou au minimum indiquer les jours manquants dans la notification.

### 4. La démo de la brique garde les bornes refusées — moyen (dépôt laraskel)

`DemoLlm::schemaRepas()` emploie toujours `minimum: 0` : avec Anthropic, l'estimation de
repas de la page de démonstration doit échouer avec la même erreur 400. Le défaut touche
toute application dérivée qui écrit un schéma.

Correction proposée : corriger la démo dans laraskel et y documenter la contrainte. Retirer
automatiquement ces bornes dans la brique est possible, mais masquerait la perte de contrôle.

### 5. Schéma et consigne se contredisent — faible (introduit)

Le gabarit demande une description « en une seule ligne courte », le schéma toujours « en une
ou deux lignes ». Les deux sont envoyés au modèle, et le but du changement est de réduire la
longueur. Aligner `PropositionMenu::schema()`.

### 6. Bornes de l'estimation incomplètes à la traduction — faible (confirmé)

La PR indique que Miam applique déjà les bornes. C'est vrai pour les minimums, avec deux
écarts dans `EstimationRepas::depuisDonnees()` :

- une quantité de 0,04 passe le test `> 0`, puis est arrondie à `0.0` au lieu d'être omise.
  Pour un aliment de la table de référence, ses calories tombent alors à 0 ;
- aucun maximum : une valeur aberrante remplit le formulaire telle quelle. La validation la
  bloque ensuite (10 000 au plus), donc sans donnée fausse enregistrée.

Correction proposée : arrondir la quantité avant de la comparer à 0.

### 7. Aucun test des valeurs hors bornes — faible

Le schéma ne protégeant plus rien, la traduction est la seule défense. Le jour invalide est
testé ; les calories négatives (repas et menu) et les quantités négatives ne le sont pas.

### 8. Le test des schémas ne couvre pas les futurs cas d'usage — faible

La liste des schémas est écrite à la main : un nouveau cas d'usage structuré (le lot 5
pourrait en ajouter) échappe au contrôle s'il n'y est pas inscrit. Le signaler dans le
commentaire de la classe, ou parcourir les classes de `App\Assistant` ayant `schema()`.

### 9. Bloc PHPDoc en double — faible (préexistant, hors PR)

`MealForm::cheminPhoto()` porte deux blocs de documentation successifs ; le premier est
périmé et à supprimer.

## Points vérifiés sans anomalie

- Calories négatives ramenées à 0, quantités négatives omises, jours 0 et 8 ignorés.
- Remplacement du menu en transaction : un échec de l'assistant laisse le menu inchangé.
- Commentaire de `JETONS_MAX` cohérent avec le comportement de la brique après la PR #21.
- Note de design toujours exacte (elle ne cite pas la valeur du plafond).
- `composer qa` et CI verts ; suite verte aussi avec la brique de la PR laraskel #21.

## Suivi des corrections (par criticité décroissante)

Corrections vérifiées par les tests, sans nouvel essai avec le vrai fournisseur.

- [x] 1. Plafond du coaching porté à 4 000 jetons (`Coaching::JETONS_MAX`)
- [x] 2. Délai de 120 s dans `.env.example`, lien entre délai et plafond documenté. À reporter
  dans le `.env` de chaque installation existante ; mise en file d'attente non retenue ici
- [x] 3. Proposition refusée si un jour reste sans repas, jours manquants nommés, menu
  existant conservé
- [x] 4. (laraskel, PR #21) Bornes retirées du schéma de démonstration, contrainte documentée
  dans le guide de l'application dérivée
- [x] 5. Description du schéma alignée sur « une seule ligne courte »
- [x] 6. Quantité arrondie avant d'être comparée à 0
- [x] 7. Tests des valeurs négatives et hors bornes
- [x] 8. Contrôle étendu à toute classe de `App\Assistant` ayant `schema()`
- [x] 9. Bloc PHPDoc périmé supprimé
