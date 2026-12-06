{{--
    Dialogue de coaching (FR-44 à FR-46). Variables : $historique (list de
    {role, texte}, du plus ancien au plus récent), $question (string), $avecImage (bool).
--}}
@if ($historique !== [])
Échanges précédents de la conversation :
@foreach ($historique as $message)

{{ $message['role'] === 'assistant' ? 'Assistant' : 'Utilisateur' }} :
{!! $message['texte'] !!}
@endforeach

---

@endif
Nouvelle question de l'utilisateur{{ $avecImage ? ' (photo jointe)' : '' }} :
{!! $question !!}

Réponds à cette question en t'appuyant sur ses données quand elles sont utiles, de
façon concise (quelques paragraphes au plus, listes bienvenues).
