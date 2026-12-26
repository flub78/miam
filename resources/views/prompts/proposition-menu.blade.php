{{--
    Proposition d'un menu de semaine (FR-54). Variables : $semaine (string),
    $saison (string), $avecRepasLibre (bool), $tolerancePct (int), $consignes (?string).
--}}
Propose un menu indicatif pour la {{ mb_strtolower($semaine) }} ({{ $saison }}), du lundi
(jour 1) au dimanche (jour 7).

- Chaque jour : petit-déjeuner, déjeuner et dîner, plus une collation si elle aide à
  tenir le budget.
- Respecte le budget calorique journalier et la cible de protéines de l'objectif en
  vigueur : la somme des repas d'un jour en reste proche (à {{ $tolerancePct }} % près).
- Tiens compte du profil : allergies (à exclure absolument), préférences, contraintes
  médicales, habitudes et analyse des habitudes.
- Privilégie des produits de saison, des plats simples à préparer et variés d'un
  jour à l'autre ; réutilise ses aliments fréquents quand ils conviennent.
- Pour chaque repas : les plats avec leurs quantités indicatives, en une seule ligne
  courte (« Filet de poulet 150 g, riz cuit 200 g, haricots verts »), et les
  kilocalories indicatives. Pas de recette ni de commentaire.
@if ($avecRepasLibre)
- Prévois exactement un **repas libre** dans la semaine (de préférence le week-end) :
  `libre` vrai, kcal 0, description « Repas libre ».
@else
- Ne prévois pas de repas libre : `libre` faux partout.
@endif
@if ($consignes !== null)

Consignes de l'utilisateur pour cette semaine :
{!! $consignes !!}
@endif
