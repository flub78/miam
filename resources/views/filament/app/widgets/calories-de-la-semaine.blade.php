@use('App\Enums\FamilleMoment')
@use('App\Services\Nombre')

<x-filament-widgets::widget>
    <x-filament::section heading="Calories de la semaine">
        @if ($familles === [])
            <p class="text-sm">Aucun repas noté depuis lundi.</p>
        @else
            <ul class="grid gap-2.5 text-sm">
                @foreach ($jours as $jour)
                    <li class="flex items-center gap-3">
                        <span class="w-9 shrink-0 font-medium">{{ $jour['jour']->translatedFormat('D') }}</span>
                        <span class="flex h-5 min-w-0 flex-1 gap-0.5">
                            @foreach (array_filter($jour['parts']) as $famille => $kcal)
                                @php($detail = FamilleMoment::from($famille)->libelle().' : '.Nombre::entier($kcal).' kcal')
                                <span
                                    class="miam-barre {{ FamilleMoment::from($famille)->classe() }} h-full first:rounded-s-full last:rounded-e-full"
                                    style="width: {{ round(100 * $kcal / $maximum, 2) }}%"
                                    title="{{ $detail }}"
                                ><span class="sr-only">{{ $detail }}</span></span>
                            @endforeach
                        </span>
                        <span class="w-20 shrink-0 text-end font-medium">{{ $jour['total'] === 0 ? '—' : Nombre::entier($jour['total']).' kcal' }}</span>
                    </li>
                @endforeach
            </ul>
            <ul class="mt-4 flex flex-wrap gap-x-4 gap-y-1 text-xs">
                @foreach ($familles as $famille)
                    <li class="flex items-center gap-1.5">
                        <span class="miam-barre {{ $famille->classe() }} size-3 rounded"></span>{{ $famille->libelle() }}
                    </li>
                @endforeach
            </ul>
        @endif
    </x-filament::section>
</x-filament-widgets::widget>
