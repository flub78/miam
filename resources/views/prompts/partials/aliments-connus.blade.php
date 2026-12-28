{{-- Variable : $alimentsConnus (list, AssistantContext::alimentsConnus()). --}}
Aliments connus (quantité en g, ml, cc ou cs, sauf unité indiquée après « | ») :
@foreach ($alimentsConnus as $aliment)
{!! $aliment['nom'] !!}{!! $aliment['portion'] === null ? '' : ' | '.($aliment['pour_100'] ? 'g, ml, cc, cs, ' : ($aliment['cuillere'] ? 'cc, cs, ' : '')).'pièce ou portion = '.$aliment['portion'] !!}
@endforeach
