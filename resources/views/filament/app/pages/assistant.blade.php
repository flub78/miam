<x-filament-panels::page>
    <x-filament::section>
        <p class="text-sm text-gray-600 dark:text-gray-400">
            L'assistant répond comme un diététicien : il s'appuie sur votre profil, vos objectifs,
            vos pesées, vos repas et votre table de référence, et dit quand les données ne suffisent
            pas. Il ne remplace pas un avis médical. Vos conversations sont gardées sur
            votre compte ; personne d'autre ne les voit dans Miam, et vous pouvez les supprimer.
        </p>
    </x-filament::section>

    @foreach ($messages as $message)
        @if ($message['role'] === 'utilisateur')
            <div class="miam-carte miam-teinte-1 ms-auto max-w-3xl px-4 py-3 text-sm">
                <p class="whitespace-pre-line">{{ $message['texte'] }}</p>
                @if ($message['photo'])
                    <p class="mt-1 text-xs">Photo jointe</p>
                @endif
            </div>
        @else
            <x-filament::section>
                <x-laraskel-markdown::texte :texte="$message['texte']" />
                <p class="mt-3 text-xs text-gray-500">{{ $message['mention'] }}</p>
            </x-filament::section>
        @endif
    @endforeach

    <form wire:submit="envoyer" class="grid gap-y-4">
        {{ $this->form }}

        {{-- wire:target est nécessaire au bouton pour afficher son indicateur d'attente --}}
        <div class="flex flex-wrap items-center gap-3">
            <x-filament::button type="submit" icon="heroicon-o-paper-airplane" wire:target="envoyer">
                Envoyer
            </x-filament::button>

            <p role="status" class="text-sm text-gray-600 dark:text-gray-400">
                <span wire:loading wire:target="envoyer" class="animate-pulse">
                    L'assistant prépare sa réponse… Cela peut prendre une minute ou plus.
                </span>
            </p>
        </div>
    </form>

    @if ($conversationId === null && ($recentes = $this->recentes())->isNotEmpty())
        <x-filament::section heading="Reprendre une conversation">
            <ul class="grid gap-y-2 text-sm">
                @foreach ($recentes as $conversation)
                    <li class="flex flex-wrap items-baseline justify-between gap-x-4">
                        <x-filament::link :href="\App\Filament\App\Pages\Assistant::urlDe($conversation)">{{ $conversation->title }}</x-filament::link>
                        <span class="text-xs text-gray-500 dark:text-gray-400">{{ $conversation->updated_at->format('d/m/Y H:i') }}</span>
                    </li>
                @endforeach
            </ul>
        </x-filament::section>
    @endif
</x-filament-panels::page>
