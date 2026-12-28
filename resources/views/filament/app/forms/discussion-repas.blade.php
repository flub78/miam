{{-- Discussion sur le repas (FR-74). Variable : $messages (list, DiscuteDuRepas::$messagesDuRepas). --}}
<div class="grid gap-y-3" aria-live="polite">
    @foreach ($messages as $message)
        @if ($message['role'] === 'utilisateur')
            <div class="miam-carte miam-teinte-1 ms-auto max-w-3xl px-4 py-3 text-sm">
                <p class="whitespace-pre-line">{{ $message['texte'] }}</p>
            </div>
        @else
            <div class="rounded-xl border border-gray-200 px-4 py-3 text-sm dark:border-white/10">
                <div class="fi-prose">
                    {!! \Illuminate\Support\Str::markdown($message['texte'], ['html_input' => 'escape', 'allow_unsafe_links' => false]) !!}
                </div>
                @if ($message['changements'] === [])
                    <p class="mt-2 font-medium">Aucun aliment modifié.</p>
                @else
                    <ul class="mt-2 list-disc ps-5 font-medium">
                        @foreach ($message['changements'] as $changement)
                            <li>{{ $changement }}</li>
                        @endforeach
                    </ul>
                @endif
                <p class="mt-3 text-xs text-gray-500">{{ $message['mention'] }}</p>
            </div>
        @endif
    @endforeach
</div>
