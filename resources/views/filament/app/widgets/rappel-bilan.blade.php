<x-filament-widgets::widget>
    @if ($du)
        <x-filament::section
            icon="heroicon-o-clipboard-document-check"
            icon-color="warning"
            heading="Il est temps de faire votre bilan"
            :description="$retard > 0 ? 'Prévu depuis '.$retard.' '.($retard > 1 ? 'jours' : 'jour').'.' : 'Prévu aujourd\'hui.'"
        >
            <div class="flex flex-wrap items-center gap-3">
                <x-filament::button tag="a" :href="\App\Filament\App\Pages\Bilan::getUrl()">Faire le bilan</x-filament::button>
                <x-filament::button color="gray" wire:click="reporter">Reporter de {{ \App\Services\ReviewSchedule::JOURS_REPORT }} jours</x-filament::button>
            </div>
        </x-filament::section>
    @endif
</x-filament-widgets::widget>
