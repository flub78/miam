<x-filament-panels::page>
    <x-filament::section heading="Importer un historique" description="Ajoute à votre compte les pesées, les repas, les tours de taille ou les masses grasses d'un fichier. Une ligne déjà présente n'est pas ajoutée une seconde fois : vous pouvez corriger un fichier et le réimporter.">
        <div class="grid gap-y-4">
            {{-- Un fichier à la fois : la zone est neutralisée (`inert`) pendant l'envoi et
                 l'import, sinon un second dépôt annulerait le premier. Un fichier lâché
                 dessus est alors ignoré, au lieu d'être ouvert par le navigateur. --}}
            <div wire:key="depot-{{ $depots }}" x-on:dragover.prevent x-on:drop.prevent
                x-data="{
                    occupe: false,
                    {{-- en JavaScript : un attribut HTML perdrait les majuscules de ces évènements --}}
                    init() {
                        // dès le dépôt, avant l'envoi, sauf si le navigateur refuse le fichier
                        this.$el.addEventListener('FilePond:addfile', (evenement) => this.occupe = ! evenement.detail.error)
                        for (const fin of ['processfile', 'processfileabort', 'removefile']) {
                            this.$el.addEventListener(`FilePond:${fin}`, () => this.occupe = false)
                        }
                    },
                }">
                <div x-bind:inert="occupe" x-bind:class="occupe && 'opacity-60'">
                    {{ $this->form }}
                </div>
            </div>

            <p role="status" class="text-sm text-gray-600 dark:text-gray-400">
                <span wire:loading wire:target="_finishUpload" class="animate-pulse">Import en cours…</span>
            </p>
        </div>
    </x-filament::section>

    @if ($rapport)
        <x-filament::section :heading="'Dernier import : '.$rapport->source_filename" :description="$rapport->kind->libelle().', le '.$rapport->created_at->translatedFormat('j F Y à H:i')">
            <dl class="grid grid-cols-2 gap-4 text-sm md:grid-cols-4">
                @foreach (['Lignes lues' => $rapport->rows_total, 'Importées' => $rapport->rows_imported, 'Déjà présentes' => $rapport->rows_skipped, 'Rejetées' => $rapport->rows_rejected] as $libelle => $nombre)
                    <div>
                        <dt class="text-gray-600 dark:text-gray-400">{{ $libelle }}</dt>
                        <dd class="text-xl font-semibold">{{ \App\Services\Nombre::entier($nombre) }}</dd>
                    </div>
                @endforeach
            </dl>

            @if ($rapport->rows_rounded > 0)
                <p class="mt-4 text-sm">
                    Lignes importées avec une valeur arrondie : {{ $rapport->rows_rounded }}. Miam garde une décimale
                    pour les poids, les protéines et les mensurations, aucune pour les calories.
                </p>
            @endif

            @if ($rejets->isNotEmpty())
                <p class="mt-6 text-sm">
                    Corrigez ces lignes dans votre fichier, puis importez-le à nouveau en entier.
                    @if ($rapport->rows_rejected > $rejets->count())
                        Seules les {{ $rejets->count() }} premières sont affichées.
                    @endif
                </p>
                <ul class="mt-3 grid gap-3 text-sm">
                    @foreach ($rejets as $rejet)
                        <li class="rounded-lg border border-gray-200 p-3 dark:border-white/10">
                            <p><strong>Ligne {{ $rejet->line_no }}</strong> : {{ $rejet->reason }}</p>
                            <p class="mt-1 break-words font-mono text-xs text-gray-600 dark:text-gray-400">{{ \Illuminate\Support\Str::limit($rejet->raw, 300) }}</p>
                        </li>
                    @endforeach
                </ul>
            @endif
        </x-filament::section>
    @endif

    <x-filament::section heading="Exporter mes données" description="Fichiers CSV au même format, que Miam sait réimporter.">
        <div class="flex flex-wrap gap-3">
            {{ $this->exporterPeseesAction }}
            {{ $this->exporterRepasAction }}
            {{ $this->exporterToursDeTailleAction }}
            {{ $this->exporterMassesGrassesAction }}
        </div>
        <p class="mt-4 text-sm text-gray-600 dark:text-gray-400">
            Ces fichiers ne contiennent pas tout : l'heure et le contexte des repas, le détail des
            aliments, les photos et la masse musculaire n'y figurent pas.
        </p>
    </x-filament::section>
</x-filament-panels::page>
