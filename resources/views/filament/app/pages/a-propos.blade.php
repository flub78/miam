<x-filament-panels::page>
    <x-filament::section>
        <div class="grid gap-y-4">
            <p>Miam vous aide à suivre votre poids et votre alimentation, sur ordinateur et smartphone, avec un assistant pour estimer vos repas et faire le point.</p>

            @if ($version)
                <dl class="grid grid-cols-2 gap-4 text-sm">
                    <div>
                        <dt class="text-gray-600 dark:text-gray-400">Déployé le</dt>
                        <dd class="font-medium">{{ $version->date->format('d/m/Y à H:i') }}</dd>
                    </div>
                    <div>
                        <dt class="text-gray-600 dark:text-gray-400">Commit</dt>
                        <dd class="font-medium">{{ $version->commit }}</dd>
                    </div>
                </dl>
            @else
                <p class="text-sm text-gray-600 dark:text-gray-400">Version de développement : la date et le numéro de commit s'affichent une fois l'application déployée.</p>
            @endif
        </div>
    </x-filament::section>
</x-filament-panels::page>
