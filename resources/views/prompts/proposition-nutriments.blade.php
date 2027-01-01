{{--
    Glucides, lipides et fibres manquants de la table de référence (FR-82).
    Variable : $demandes (list, voir App\Assistant\PropositionNutriments).
--}}
Donne les glucides (fibres non comprises), les lipides et les fibres, en grammes, de chacun des
aliments ci-dessous, pour la quantité indiquée entre parenthèses.

@foreach ($demandes as $rang => $demande)
{!! $rang + 1 !!}. {!! $demande['nom'] !!} ({!! $demande['base'] !!}) : {!! $demande['kcal'] !!} kcal{!! $demande['proteines'] === null ? '' : ', protéines '.$demande['proteines'].' g' !!}@if ($demande['officiel'] !== null). Aliment officiel au nom proche, pour 100 g, à vérifier : {!! $demande['officiel'] !!}@endif

@endforeach

Les valeurs doivent s'accorder avec les calories et les protéines données : 4 kcal par gramme de
glucides ou de protéines, 9 par gramme de lipides, 2 par gramme de fibres. L'aliment officiel au nom
proche peut être un autre aliment : écarte-le si ses calories diffèrent nettement. Pour un produit de
marque, sers-toi de ce que tu en sais, sinon d'un produit comparable. Réponds null plutôt que
d'inventer une valeur que tu ne sais pas estimer.
