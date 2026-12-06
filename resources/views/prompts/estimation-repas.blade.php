{{--
    Estimation d'un repas (FR-15, FR-16, FR-25). Variables : $description (?string),
    $avecImage (bool), $tableReference (list, AssistantContext::tableReference()).
--}}
Estime l'apport calorique du repas{{ $avecImage ? ' visible sur la photo jointe' : '' }}{{ filled($description) ? ($avecImage ? ', complété par la description ci-dessous' : ' décrit ci-dessous') : '' }}.

Pour chaque aliment, donne :
- son nom, court et en français (« riz basmati cuit », « poulet rôti ») ;
- une quantité plausible et son unité : « g » pour un solide, « ml » pour un liquide,
  « pièce » pour un aliment compté (œuf, fruit, biscuit), « portion » sinon ;
- ses kilocalories pour cette quantité.

Si un aliment figure dans la table de référence de l'utilisateur ci-dessous, reprends
son nom exact et calcule ses calories à partir de sa valeur (pour 100 g / 100 ml, ou
par portion) : elle a été établie par l'utilisateur et prime sur tes estimations.

Donne ensuite le total, puis, dans « remarque », en une phrase, ce qui rend
l'estimation incertaine (quantité difficile à juger, sauce, cuisson…), ou laisse-la
vide. Ne devine pas un aliment que tu ne vois pas ou qui n'est pas décrit.
@if (filled($description))

Description : {!! $description !!}
@endif
@if ($tableReference !== [])

Table de référence de l'utilisateur (JSON) :
{!! json_encode($tableReference, JSON_UNESCAPED_UNICODE) !!}
@endif
