<x-filament-panels::page>
    <p class="text-sm text-gray-600 dark:text-gray-400">
        Votre document de travail : ce qui vous freine, ce sur quoi vous pouvez vous appuyer,
        les hypothèses à vérifier sur vos données (la vue « Contextes » y aide) et les
        stratégies que vous essayez. L'assistant le lit à chaque question.
    </p>

    <x-filament::section>
        <livewire:laraskel-markdown.texte :type="\App\Models\HabitAnalysis::TEXTE" />
    </x-filament::section>
</x-filament-panels::page>
