{{--
    Conseil sur les objectifs (FR-69). Variables : $poidsCible (float), $rythme (?float,
    kg/semaine, null : à proposer), $rythmeMax (float), $calcul (?DetailBudget), $plancher (int, kcal).
--}}
L'utilisateur fixe ses objectifs. Il vise {{ $poidsCible }} kg, @if ($rythme === null)et te demande à quel rythme.@elseif ($rythme > 0)à {{ $rythme }} kg de perte par semaine.@else sans perte de poids (maintien).@endif

Conseille-lui, pour sa situation :
- un budget calorique quotidien, qui est un plafond à tenir la plupart des jours ;
- des calories visées : un objectif souple, sous le budget, jugé en moyenne sur la
  semaine, que l'on peut manquer un jour sans que ce soit un échec ;
- des protéines visées, et le minimum à respecter en moyenne sur la semaine.
@if ($rythme === null)
- un rythme de perte durable, de 0 (maintien) à {{ $rythmeMax }} kg par semaine, tenable pour lui,
  et un budget qui lui corresponde : 1 kg par semaine représente 1100 kcal de moins par jour.
@endif

@if ($calcul !== null && $rythme === null)
Calcul de l'application : maintenance {{ $calcul->maintenance }} kcal. Pars de cette valeur, et
écarte-t'en seulement si le suivi réel le justifie.
@elseif ($calcul !== null)
Calcul de l'application pour ce rythme : maintenance {{ $calcul->maintenance }} kcal, déficit
{{ $calcul->deficit }} kcal, budget {{ $calcul->budget }} kcal. Pars de ces valeurs, et écarte-t'en
seulement si le suivi réel le justifie.
@else
L'application n'a pas pu calculer de budget (profil ou poids incomplet) : reste prudent et
dis ce qui manque.
@endif
Ne descends jamais sous {{ $plancher }} kcal. Tiens compte de l'âge, des contraintes médicales
et de ce que l'utilisateur mange réellement : un objectif hors de portée ne sert à rien.

Dans « explication », dis en trois à cinq phrases simples, sans mise en forme, pourquoi ces
valeurs lui conviennent.
