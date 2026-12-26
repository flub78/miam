<x-filament-panels::page>
    <x-filament::section>
        <p class="text-sm text-gray-600 dark:text-gray-400">
            L'assistant répond comme un diététicien : il s'appuie sur votre profil, vos objectifs,
            vos pesées, vos repas et votre table de référence, et dit quand les données ne suffisent
            pas. Il ne remplace pas un avis médical. La conversation n'est pas conservée : elle
            disparaît quand vous quittez la page.
        </p>
    </x-filament::section>

    @foreach ($messages as $message)
        @if ($message['role'] === 'utilisateur')
            <div class="ms-auto max-w-3xl rounded-lg bg-primary-50 px-4 py-3 text-sm dark:bg-white/5">
                <p class="whitespace-pre-line">{{ $message['texte'] }}</p>
                @if ($message['photo'])
                    <p class="mt-1 text-xs text-gray-500">Photo jointe</p>
                @endif
            </div>
        @else
            <x-filament::section>
                <div class="fi-prose">
                    {!! \Illuminate\Support\Str::markdown($message['texte'], ['html_input' => 'escape', 'allow_unsafe_links' => false]) !!}
                </div>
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
</x-filament-panels::page>
