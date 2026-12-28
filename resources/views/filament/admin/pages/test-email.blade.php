<x-filament-panels::page>
    <form wire:submit="envoyer" class="grid gap-y-6">
        {{ $this->form }}

        <div>
            <x-filament::button type="submit">Envoyer</x-filament::button>
        </div>
    </form>

    <div role="status">
        @if ($resultat)
            <x-filament::section
                :icon="match ($resultat['couleur']) { 'success' => 'heroicon-o-check-circle', 'warning' => 'heroicon-o-exclamation-triangle', default => 'heroicon-o-x-circle' }"
                :icon-color="$resultat['couleur']"
            >
                <x-slot name="heading">{{ $resultat['titre'] }}</x-slot>

                <div class="grid gap-y-2 text-sm">
                    @foreach ($resultat['messages'] as $message)
                        <p class="break-words whitespace-pre-line">{{ $message }}</p>
                    @endforeach
                </div>
            </x-filament::section>
        @endif
    </div>
</x-filament-panels::page>
