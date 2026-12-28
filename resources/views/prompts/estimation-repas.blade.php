{{--
    Estimation d'un repas (FR-15, FR-16, FR-25). Variables : $description (?string),
    $avecImage (bool), $alimentsConnus (list, AssistantContext::alimentsConnus()).
--}}
Identifie les aliments et les quantités du repas{{ $avecImage ? ' visible sur la photo jointe' : '' }}{{ filled($description) ? ($avecImage ? ', complété par la description ci-dessous' : ' décrit ci-dessous') : '' }}.

Pour chaque aliment, donne :
- son nom, court et en français (« riz basmati cuit », « poulet rôti ») ;
- une quantité plausible et son unité : « g » pour un solide, « ml » pour un liquide,
  « cc » ou « cs » pour une cuillère à café ou à soupe (sauce, huile, confiture),
  « pièce » pour un aliment compté (œuf, fruit, biscuit), « portion » sinon ;
- « kcal_reference » : ses kilocalories pour 100 g ou 100 ml si l'unité est « g » ou
  « ml », par cuillère, pièce ou portion sinon ;
- « proteines_reference » : ses protéines en grammes, pour la même référence.
L'application calcule les calories et les protéines du repas.
@if ($alimentsConnus !== [])

L'application connaît déjà les calories des aliments listés plus bas. Si un aliment du
repas y figure, reprends son nom exact, dans une unité admise pour lui, et laisse
« kcal_reference » à null, mais donne ses protéines. N'y rattache pas un aliment différent.
@endif

Donne enfin, dans « remarque », en une phrase, ce qui rend
l'estimation incertaine (quantité difficile à juger, sauce, cuisson…), ou laisse-la
vide. Ne devine pas un aliment que tu ne vois pas ou qui n'est pas décrit.
@if (filled($description))

Description : {!! $description !!}
@endif
@if ($alimentsConnus !== [])

Aliments connus (quantité en g, ml, cc ou cs, sauf unité indiquée après « | ») :
@foreach ($alimentsConnus as $aliment)
{!! $aliment['nom'] !!}{!! $aliment['portion'] === null ? '' : ' | '.($aliment['pour_100'] ? 'g, ml, cc, cs, ' : ($aliment['cuillere'] ? 'cc, cs, ' : '')).'pièce ou portion = '.$aliment['portion'] !!}
@endforeach
@endif
