@use('App\Services\Nombre')

<x-filament-widgets::widget>
    <x-filament::section heading="Aujourd'hui">
        @if ($budget === null)
            <p class="text-sm">
                <x-filament::link :href="\App\Filament\App\Pages\Objectifs::getUrl()">Fixez un objectif</x-filament::link>
                pour suivre votre budget du jour.
            </p>
        @else
            <div class="relative mx-auto max-w-56">
                {{-- Le texte au centre dit tout : les anneaux (calories, puis protéines à l'intérieur) sont décoratifs. --}}
                <svg viewBox="0 0 200 200" class="block w-full" aria-hidden="true">
                    <defs>
                        <linearGradient id="miam-anneau">
                            <stop style="stop-color: var(--miam-teinte-2-vif)" />
                            <stop offset="1" style="stop-color: var(--miam-teinte-1-vif)" />
                        </linearGradient>
                    </defs>
                    <circle cx="100" cy="100" r="88" fill="none" stroke-width="16" style="stroke: color-mix(in srgb, var(--miam-teinte-1-vif) 20%, transparent)" />
                    @if ($part > 0)
                        <circle
                            cx="100" cy="100" r="88" fill="none" stroke-width="16" stroke-linecap="round"
                            pathLength="100" stroke-dasharray="{{ $part }} 100" transform="rotate(-90 100 100)"
                            style="stroke: {{ $restant < 0 ? 'var(--miam-teinte-4-vif)' : 'url(#miam-anneau)' }}"
                        />
                    @endif
                    @if ($repere !== null)
                        <line x1="100" y1="1" x2="100" y2="23" stroke-width="4" stroke="currentColor" transform="rotate({{ $repere }} 100 100)" />
                    @endif
                    @if ($cibleProteines !== null)
                        <circle cx="100" cy="100" r="70" fill="none" stroke-width="8" style="stroke: color-mix(in srgb, var(--miam-teinte-3-vif) 20%, transparent)" />
                        @if ($partProteines > 0)
                            <circle
                                cx="100" cy="100" r="70" fill="none" stroke-width="8" stroke-linecap="round"
                                pathLength="100" stroke-dasharray="{{ $partProteines }} 100" transform="rotate(-90 100 100)"
                                style="stroke: var(--miam-teinte-3-vif)"
                            />
                        @endif
                        @if ($repereProteines !== null)
                            <line x1="100" y1="24" x2="100" y2="36" stroke-width="3" stroke="currentColor" transform="rotate({{ $repereProteines }} 100 100)" />
                        @endif
                    @endif
                </svg>
                <div class="absolute inset-0 grid place-content-center text-center text-sm">
                    <span>{{ $restant < 0 ? 'Dépassé de' : 'Il reste' }}</span>
                    <strong class="miam-chiffre text-4xl">{{ Nombre::entier(abs($restant)) }}</strong>
                    <span>kcal</span>
                    <span class="mt-1" style="color: color-mix(in srgb, var(--miam-teinte-3-vif) 70%, currentColor)">
                        <strong>{{ Nombre::entier($proteines) }} g</strong>{{ $cibleProteines === null ? '' : ' sur '.Nombre::entier($cibleProteines) }}
                    </span>
                    <span class="text-xs">de protéines</span>
                </div>
            </div>
            <p class="mt-4 text-center text-sm">{{ Nombre::entier($calories) }} kcal consommées sur {{ Nombre::entier($budget) }}</p>
            @if ($visees !== null && $restant >= 0)
                <p class="mt-1 text-center text-sm">
                    @if ($calories <= $visees)
                        Visé : {{ Nombre::entier($visees) }} kcal, encore {{ Nombre::entier($visees - $calories) }}.
                    @else
                        Au-delà des {{ Nombre::entier($visees) }} kcal visées, mais dans le budget.
                    @endif
                </p>
            @endif
            @if ($reservesProteines !== '')
                <p class="mt-1 text-center text-sm">Protéines : {{ Str::lcfirst($reservesProteines) }}</p>
            @endif
        @endif
    </x-filament::section>
</x-filament-widgets::widget>
