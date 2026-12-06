<x-filament-panels::page>
    <p class="text-sm text-gray-600 dark:text-gray-400">
        Votre document de travail : ce qui vous freine, ce sur quoi vous pouvez vous appuyer,
        les hypothèses à vérifier sur vos données (la vue « Contextes » y aide) et les
        stratégies que vous essayez. L'assistant le lit à chaque question.
    </p>

    <form wire:submit="enregistrer" class="grid gap-y-6">
        {{ $this->form }}

        <div>
            <x-filament::button type="submit">Enregistrer</x-filament::button>
        </div>
    </form>
</x-filament-panels::page>
