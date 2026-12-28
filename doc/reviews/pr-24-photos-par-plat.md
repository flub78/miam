# Revue de la PR #24 — Une photo par plat, discussion sur un repas, valeurs proportionnelles

Branche `feat/photos-par-plat`, commits `9aaf041` et `39e1ab0`, revue du 2026-12-28.
Vérifications : lecture du diff, CI verte, défauts 1 à 5 reproduits par des tests temporaires
(supprimés). Le rendu dans un navigateur et sur smartphone n'a pas été vu.

Le cumul des photos et la discussion fonctionnent, et l'isolation des photos est conservée. À
corriger avant la fusion : le point 1, qui touche l'ordre de saisie le plus courant et donne des
calories fausses sans avertir, et le point 2, qui compte des aliments deux fois.

## Problèmes

### Importants

**1. Les calories ne suivent pas la quantité après un changement d'unité.**
`MealForm.php`, `suivreLaQuantite()`. Saisir la quantité 2, choisir l'unité « pièce », taper
160 kcal, puis passer la quantité à 3 : les calories restent à 160 au lieu de 240. À 6, elles
affichent 320 au lieu de 480. Le marqueur `unite_changee`, posé par le changement d'unité, n'est
levé que par la quantité suivante, même si une valeur a été tapée entre-temps pour la quantité
affichée. C'est l'ordre des champs du formulaire, et « g » est l'unité par défaut : le cas est
fréquent, et contraire à FR-75. Correction : lever le marqueur, pour ce champ, quand
l'utilisateur tape une valeur (`reprendreLaSaisie()`).

**2. Une ancienne photo est réanalysée et ses aliments sont comptés deux fois.**
`photosDejaEstimees()`. Un repas antérieur à cette version a des aliments sans photo d'origine.
Si on lui ajoute un dessert photographié et qu'on l'enregistre, seule la photo du dessert passe
ensuite pour estimée. À la réouverture, **Estimer** renvoie l'ancienne photo : « Riz, Tarte »
devient « Riz, Tarte, Riz ». Même effet pour une photo dont on a supprimé tous les aliments.
L'état « estimée » est déduit des aliments alors qu'il n'est pas enregistré. Correction :
l'enregistrer avec le repas ; à défaut, considérer estimées toutes les photos d'un repas
enregistré qui a des aliments, au prix d'une photo jointe sans estimation, qu'il faudrait
supprimer et rejoindre.

**3. Une seule photo lourde bloque la discussion et l'estimation.** Le formulaire accepte 10 Mo par
photo, la brique `laraskel-llm` en refuse plus de 5. La discussion envoyant toutes les photos à
chaque message, une photo de 6 Mo la rend impossible pour tout le repas (« Image trop lourde »),
sans dire laquelle. Seul **Prendre une photo** réduit l'image ; **Parcourir** ne le fait pas. De
plus, six photos de 5 Mo dépasseraient la taille de requête admise par Anthropic (32 Mo ; non
essayé). Correction : réduire aussi les photos choisies dans la galerie, et aligner la limite du
champ sur celle de la brique, comme la page **Assistant**.

### Mineurs

**4. Une valeur donnée pour un aliment sans quantité est ignorée.** `CorrectionRepas::modifier()`.
La quantité est facultative. Pour « Tarte, 500 kcal » sans quantité, « elle faisait 300 kcal » ne
change rien : l'assistant répond qu'il a corrigé, Miam affiche « Aucun aliment modifié ».
Correction : appliquer la valeur telle quelle, ou signaler « Non appliqué : quantité manquante ».

**5. Des calories imposées dans la discussion se perdent au renommage.** `modifier()` retire la source
des protéines, pas celle des calories (`kcal_source`). Si elles venaient de la table, puis ont été
fixées à 150 par la discussion, renommer l'aliment les efface, alors qu'une valeur tapée est gardée.

**6. Un aliment ajouté avec une valeur de l'utilisateur la prend comme valeur par défaut.**
`discuter()` et `avecDefauts()`. Vider le champ redonne la valeur imposée, et non celle des tables
comme le prévoit FR-75.

**7. La remarque de l'assistant peut citer un mauvais numéro de photo.** Les photos envoyées sont
numérotées à partir de 1 à chaque estimation. Si seule la troisième est nouvelle, la remarque peut
parler de « la photo 1 » quand l'écran affiche « Photo 3 ».

**8. Les fichiers sont effacés avant la fin de la transaction.** `Meal::retirerPhotos()` : si la
transaction échoue après l'effacement, le repas désigne des photos disparues. Peu probable ;
effacer après validation (`DB::afterCommit()`).

**9. Coût de la discussion.** Toutes les photos sont renvoyées à chaque message, même pour « 100 g de
riz ». Choix assumé, mais absent de la conception ; à y noter, ou n'envoyer que les photos au
premier message et à la demande.

### Style et complexité

**10. `MealForm` devient trop gros.** 547 lignes avant, 918 après, avec quatre sujets mêlés : champs,
photos, assistant, valeurs de référence. Ce dernier tient à sept des huit champs cachés par ligne, dont
l'interaction explique le point 1. Extraire au moins les valeurs de référence dans une classe
sans dépendance à Filament, testable directement.

**11. Duplications.** Les bulles de `discussion-repas.blade.php` reprennent celles de
`assistant.blade.php` ; `CorrectionRepas::decimal()` double en partie `Nombre::decimal()` ;
`CorrectionRepas` appelle `Coaching::historiqueBorne()`, rendue publique pour l'occasion.

**12. La table de référence entière est relue** à la première modification de quantité d'une ligne
(`referenceDeLaTable()`), puis parfois une seconde fois (`proposerLesValeurs()`). Sans effet
sensible à la taille actuelle ; `once()` suffirait.

### Tests et documentation

**13. Les cas des points 1 à 6 ne sont pas testés.** Le test du changement d'unité ne tape aucune
valeur entre l'unité et la quantité.

**14. Parcours non vus à l'écran** : plusieurs **Prendre une photo** de suite, suppression d'une
photo, discussion. Le comportement du champ d'envoi (FilePond) n'est couvert par aucun test.

## Vérifié, sans défaut

- Photo d'un autre utilisateur : refusée à l'estimation, à la discussion et à l'enregistrement.
- Discussion non modifiable depuis le navigateur ; HTML de la réponse neutralisé.
- Modifications désignées par numéro : un retrait ne décale pas les suivantes ; un numéro inconnu
  est signalé ; une ligne non citée ne change pas.
- Fichier disparu du disque : les aliments restent.
- Migration et retour en arrière sur une copie de 728 repas et 640 aliments : données intactes.
- Format de réponse accepté par le vrai modèle, pour l'estimation et la discussion.

## Suivi

Les points 1 à 8 sont corrigés, avec leurs tests. Pour le point 2, les photos estimées sont
enregistrées avec le repas (`estimated_photo_paths`). Pour le point 3, une image glissée ou collée
n'est pas réduite : le champ refuse celle qui est trop lourde.

- [x] 1. Quantité → unité → valeur → quantité : lever `unite_changee` à la saisie
- [x] 2. Photos déjà estimées : ne plus réanalyser une ancienne photo
- [x] 3. Photos lourdes : réduction à l'envoi et limite commune avec la brique
- [x] 13. Tests des points 1 à 6 (avec chaque correction)
- [ ] 14. Essai dans un navigateur et sur smartphone
- [x] 4. Valeur donnée pour un aliment sans quantité
- [x] 5. Calories imposées perdues au renommage
- [x] 6. Valeur par défaut d'un aliment ajouté avec une valeur imposée
- [x] 7. Numéro de photo dans la remarque
- [x] 8. Effacement des fichiers après la transaction
- [ ] 10. Extraire les valeurs de référence de `MealForm`
- [ ] 9. Coût de la discussion : noter ou réduire
- [ ] 11. Duplications
- [ ] 12. Lecture répétée de la table de référence
