{{--
    Estimation d'un repas (FR-15, FR-16, FR-25). Variables : $description (?string),
    $numeros (list<int>, numéros des photos jointes), $dejaComptes (list<string>, aliments déjà dans le repas),
    $alimentsConnus (list, AssistantContext::alimentsConnus()).
--}}
Identifie les aliments et les quantités du repas{{ match (true) { count($numeros) > 1 => ' visibles sur les '.count($numeros).' photos jointes', count($numeros) === 1 => ' visible sur la photo jointe', default => '' } }}{{ filled($description) ? ($numeros !== [] ? ', complété par la description ci-dessous' : ' décrit ci-dessous') : '' }}.
@if ($numeros !== [])

@include('prompts.partials.numeros-photos')
@endif
@if (count($numeros) > 1)

Chaque photo montre en principe une partie différente du repas (entrée, plat, dessert…) :
donne les aliments de toutes les photos. Si un même plat apparaît sur deux photos, ne le
compte qu'une fois.
@endif

Pour chaque aliment, donne :
- son nom, court et en français (« riz basmati cuit », « poulet rôti ») ;
- une quantité plausible et son unité : « g » pour un solide, « ml » pour un liquide,
  « cc » ou « cs » pour une cuillère à café ou à soupe (sauce, huile, confiture),
  « pièce » pour un aliment compté (œuf, fruit, biscuit), « portion » sinon ;
- « kcal_reference » : ses kilocalories pour 100 g ou 100 ml si l'unité est « g » ou
  « ml », par cuillère, pièce ou portion sinon ;
- « proteines_reference » : ses protéines en grammes, pour la même référence ;
- « glucides_reference » (fibres non comprises), « lipides_reference » et « fibres_reference » :
  de même, en accord avec ses calories ; null si tu ne sais pas les estimer ;
- « photo » : le numéro de la photo où il est visible, ou null s'il
  ne vient que de la description.
L'application calcule les calories et les nutriments du repas.
@if ($alimentsConnus !== [])

L'application connaît déjà les calories des aliments listés plus bas. Si un aliment du
repas y figure, reprends son nom exact, dans une unité admise pour lui, et laisse
« kcal_reference » à null, mais donne ses nutriments. N'y rattache pas un aliment différent.
@endif

Donne enfin, dans « remarque », en une phrase, ce qui rend
l'estimation incertaine (quantité difficile à juger, sauce, cuisson…), ou laisse-la
vide. Ne devine pas un aliment que tu ne vois pas ou qui n'est pas décrit.
@if ($dejaComptes !== [])

Le repas contient déjà les aliments suivants, relevés sur d'autres photos ou saisis par
l'utilisateur. Ne donne que ce qu'il faut leur ajouter : ne redonne pas un aliment de la
description qui y figure déjà, même sous un nom voisin. S'il n'y a rien à ajouter, rends
une liste vide.
@foreach ($dejaComptes as $aliment)
- {!! $aliment !!}
@endforeach
@endif
@if (filled($description))

Description : {!! $description !!}
@endif
@if ($alimentsConnus !== [])

@include('prompts.partials.aliments-connus')
@endif
