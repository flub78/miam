@use('App\Services\Nombre')

<x-filament-widgets::widget>
    @if ($repas !== null)
        <x-filament::section heading="Dernier repas">
            <div class="flex items-center justify-between gap-4 text-sm">
                <div class="min-w-0">
                    <p>{{ $quand }} à {{ $repas->eaten_at->format('H:i') }}</p>
                    <p class="font-medium">{{ $repas->moment }}</p>
                    @if (filled($repas->description))
                        <p class="line-clamp-2 break-words">{{ $repas->description }}</p>
                    @endif
                    <p class="font-medium">{{ Nombre::entier($repas->estimated_kcal) }} kcal</p>
                </div>
                <x-filament::button tag="a" :href="$url" icon="heroicon-m-pencil-square" class="shrink-0">Modifier</x-filament::button>
            </div>
        </x-filament::section>
    @endif
</x-filament-widgets::widget>
