@use('App\Services\Nombre')

<x-filament-panels::page>
    @if ($bilan === null)
        <x-filament::section heading="Pas encore d'objectif">
            <p class="text-sm">
                Le bilan compare votre évolution à votre objectif.
                <x-filament::link :href="\App\Filament\App\Pages\Objectifs::getUrl()">Fixez d'abord un objectif</x-filament::link>.
            </p>
        </x-filament::section>
    @elseif ($dernier !== null)
        <x-filament::section heading="Bilan du jour enregistré">
            <p class="whitespace-pre-line text-sm">{{ $dernier->conclusion }}</p>
            <p class="mt-4 text-sm">
                <x-filament::link :href="\App\Filament\App\Resources\JournalEntries\JournalEntryResource::getUrl()">Ouvrir le journal de suivi</x-filament::link>
            </p>
        </x-filament::section>
    @else
        <x-filament::section
            :heading="'Du '.$bilan->debut->format('d/m/Y').' au '.$bilan->fin->format('d/m/Y')"
            :description="$prochain?->isAfter($bilan->fin) ? 'Prochain bilan prévu le '.$prochain->format('d/m/Y').' ; vous pouvez le faire dès maintenant.' : null"
        >
            <dl class="grid grid-cols-2 gap-4 text-sm lg:grid-cols-4">
                <div class="miam-pastille miam-pastille-teinte-1">
                    <dt>Pente réelle</dt>
                    <dd class="text-xl font-semibold">{{ ($bilan->pente ?? $bilan->penteIndicative) === null ? '—' : Nombre::decimal($bilan->pente ?? $bilan->penteIndicative, 2, signe: true).' kg/sem.' }}</dd>
                    @if ($bilan->penteIndicative !== null)
                        <dd class="text-xs">sur {{ $bilan->joursIndicatifs() }} jours, à titre indicatif</dd>
                    @endif
                </div>
                <div class="miam-pastille miam-pastille-teinte-2">
                    <dt>Pente visée</dt>
                    <dd class="text-xl font-semibold">{{ Nombre::decimal($bilan->penteVisee, 2, signe: true) }} kg/sem.</dd>
                </div>
                <div class="miam-pastille miam-pastille-teinte-4">
                    <dt>Calories moyennes par jour</dt>
                    <dd class="text-xl font-semibold">{{ $bilan->consommationMoyenne === null ? '—' : Nombre::entier($bilan->consommationMoyenne).' kcal' }}</dd>
                    @if ($bilan->consommationMoyenne === null)
                        <dd class="text-xs">Trop de jours sans repas noté</dd>
                    @endif
                </div>
                <div class="miam-pastille miam-pastille-teinte-3">
                    <dt>Saisies sur 7 jours</dt>
                    <dd class="text-xl font-semibold">{{ $comptes['pesees'] }} pesée(s), {{ $comptes['repas'] }} repas</dd>
                </div>
            </dl>

            <p class="mt-6 text-sm">{{ $bilan->analyse() }}</p>

            @foreach ($bilan->constats() as $constat)
                <p class="mt-3 text-sm">{{ $constat }}</p>
            @endforeach

            @if ($bilan->maintenanceObservee === null)
                <p class="mt-3 text-sm">{{ $bilan->maintenanceIndisponible() }}</p>
            @else
                <p class="mt-3 text-sm">
                    Maintenance observée d'après vos repas et votre pente du {{ $bilan->debutMaintenance->format('d/m') }} au {{ $bilan->fin->format('d/m') }} : <strong>{{ Nombre::entier($bilan->maintenanceObservee) }} kcal</strong>
                    par jour{{ $theorique === null ? '' : ' (estimation théorique : '.Nombre::entier($theorique).' kcal)' }}.
                    Après plusieurs semaines de déficit, le corps dépense souvent un peu moins. Un écart peut aussi venir de repas oubliés ou sous-estimés.
                </p>
            @endif
        </x-filament::section>

        <x-filament::section heading="Semaine par semaine" description="Pour rapprocher un ralentissement des repas pris dans un contexte particulier." collapsible>
            <ul class="grid gap-3 text-sm">
                @foreach ($bilan->semaines() as $semaine)
                    <li class="flex flex-wrap items-center gap-x-4 gap-y-1 border-b border-gray-200 pb-3 last:border-0 last:pb-0 dark:border-white/10">
                        <strong>{{ $semaine['debut']->format('d/m') }} – {{ $semaine['fin']->format('d/m') }}</strong>
                        <span>{{ $semaine['variation'] === null ? 'poids : —' : Nombre::decimal($semaine['variation'], 2, signe: true).' kg' }}</span>
                        <span>{{ match (true) {
                            $semaine['kcal'] !== null => Nombre::entier($semaine['kcal']).' kcal/jour',
                            $semaine['suspendue'] => 'repas de la suspension non comptés',
                            default => 'aucun repas noté',
                        } }}</span>
                        @if ($semaine['suspendue'])
                            <x-filament::badge color="gray">Suspension</x-filament::badge>
                        @endif
                        @if ($semaine['ralentie'])
                            <x-filament::badge color="warning">Moins vite que visé</x-filament::badge>
                        @endif
                        @if ($semaine['contextes'] !== '')
                            <span class="text-gray-600 dark:text-gray-400">{{ $semaine['contextes'] }}</span>
                        @endif
                    </li>
                @endforeach
            </ul>
        </x-filament::section>

        <x-filament::section heading="Votre décision">
            <form wire:submit="cloturer" class="grid gap-y-6">
                {{ $this->form }}

                <div>
                    <x-filament::button type="submit" wire:target="cloturer">Enregistrer le bilan</x-filament::button>
                </div>
            </form>
        </x-filament::section>
    @endif
</x-filament-panels::page>
