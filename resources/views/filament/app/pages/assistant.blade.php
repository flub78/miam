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

        <div>
            <x-filament::button type="submit" icon="heroicon-o-paper-airplane">
                Envoyer
            </x-filament::button>
        </div>
    </form>
</x-filament-panels::page>
