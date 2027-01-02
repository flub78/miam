{{--
    Discussion sur un repas (FR-74). Variables : $lignes (list<string>, aliments du
    repas), $description (?string), $numeros (list<int>, numéros des photos jointes), $historique (list de {role,
    texte}), $message (string), $alimentsConnus (list, AssistantContext::alimentsConnus()).
--}}
L'utilisateur relit l'estimation d'un repas et en discute avec toi. Réponds-lui, et
demande les modifications des aliments que son message justifie.

Aliments du repas :
@forelse ($lignes as $ligne)
{{ $loop->iteration }}. {!! $ligne !!}
@empty
(aucun pour l'instant)
@endforelse
@if ($description !== null)

Description du repas : {!! $description !!}
@endif
@if ($numeros !== [])

Des photos du repas sont jointes : regarde-les avant de répondre.
@include('prompts.partials.numeros-photos')
@endif

Règles :
- ne modifie que ce que l'utilisateur demande ou ce que sa remarque rend faux ; à une
  simple question, réponds sans modification ;
- « ligne » est le numéro de l'aliment ci-dessus. Pour une modification, laisse à null ce
  qui ne change pas ;
- les unités sont « g », « ml », « cc », « cs » (cuillères à café et à soupe), « pièce »
  et « portion ». « kcal_reference », « proteines_reference », « glucides_reference »
  (fibres non comprises), « lipides_reference » et « fibres_reference » valent pour 100 g ou 100 ml si l'unité est « g » ou « ml », pour une cuillère, pièce ou portion sinon ;
- pour un ajout, un aliment renommé ou une unité changée, donne la quantité,
  « kcal_reference » et les références des nutriments ;
- si l'utilisateur donne ou conteste une valeur, calcule la référence correspondante
  (« 300 kcal en tout » pour 150 g : 200) et mets « valeur_de_l_utilisateur » à vrai ;
- pour un aliment « sans quantité », si l'utilisateur donne ses calories ou ses nutriments sans
  préciser de quantité, laisse « quantite » à null et donne en référence la valeur de l'aliment entier ;
- l'application recalcule les calories et les totaux et les affiche : ne les annonce pas
  dans « reponse ». Si la demande est ambiguë, pose une question plutôt que de deviner ;
- si tu n'es pas d'accord avec l'utilisateur, dis-le en une phrase, mais applique sa
  demande : il sait ce qu'il a mangé.
@if ($alimentsConnus !== [])

Pour un aliment listé ci-dessous, reprends son nom exact : l'application en connaît les calories.
@include('prompts.partials.aliments-connus')
@endif
@if ($historique !== [])

Échanges précédents (la liste des aliments ci-dessus en tient déjà compte) :
@foreach ($historique as $echange)

{{ $echange['role'] === 'assistant' ? 'Assistant' : 'Utilisateur' }} :
{!! $echange['texte'] !!}
@endforeach
@endif

---

Message de l'utilisateur :
{!! $message !!}
