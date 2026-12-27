<?php

namespace App\Filament\App\Pages;

use App\Enums\TypeHistorique;
use App\Exceptions\FichierRefuse;
use App\Models\ImportBatch;
use App\Models\User;
use App\Services\ExportHistorique;
use App\Services\ImportHistorique;
use App\Services\Nombre;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\FileUpload;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Symfony\Component\HttpFoundation\StreamedResponse;
use UnitEnum;

/**
 * Import et export de l'historique au format `pdp` (FR-56 à FR-58, FR-63),
 * déclenchés par l'utilisateur, sur ses seules données (FR-5).
 *
 * @property-read Schema $form
 */
class ImportExport extends Page
{
    /**
     * Rejets affichés au plus ; au-delà, la page donne leur nombre.
     */
    public const REJETS_AFFICHES = 100;

    protected static ?string $slug = 'import-export';

    protected static ?string $title = 'Import et export';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedArrowsUpDown;

    protected static string|UnitEnum|null $navigationGroup = 'Mon profil';

    protected static ?string $navigationLabel = 'Import et export';

    protected static ?int $navigationSort = 4;

    protected string $view = 'filament.app.pages.import-export';

    /** @var array<string, mixed>|null */
    public ?array $data = [];

    /**
     * Fichiers traités : change la clé de la zone de dépôt dans la vue, qui se vide au lieu
     * d'afficher « Traitement effectué » même pour un fichier refusé.
     */
    #[Locked]
    public int $depots = 0;

    public function mount(): void
    {
        $this->form->fill();
    }

    public function form(Schema $schema): Schema
    {
        return $schema
            ->statePath('data')
            ->components([
                FileUpload::make('fichier')
                    ->label('Fichier CSV')
                    ->acceptedFileTypes(['text/csv', 'text/plain', 'application/csv', 'application/vnd.ms-excel'])
                    ->maxSize(2048)
                    ->storeFiles(false)
                    ->afterStateUpdated(function (mixed $state): void {
                        // vide quand l'utilisateur retire un fichier refusé
                        if (filled($state)) {
                            $this->importer();
                        }
                    })
                    ->helperText('L\'import démarre dès que le fichier est déposé. weight.csv (pesées), food.csv (repas), waist.csv (tours de taille) ou bodyfat.csv (masses grasses), un fichier à la fois, 2 Mo au plus. Miam reconnaît le type à la première ligne.'),
            ]);
    }

    /**
     * Lancé par le dépôt du fichier, sans autre validation : une donnée déjà
     * présente n'est jamais ajoutée deux fois.
     */
    private function importer(): void
    {
        try {
            $rapport = $this->importerFichier();
        } catch (FichierRefuse|ValidationException $refus) {
            Notification::make()->danger()
                ->title('Fichier refusé, rien n\'a été importé')
                ->body($refus instanceof FichierRefuse ? $refus->getMessage() : 'Ce fichier est vide, n\'est pas un CSV ou dépasse 2 Mo. Vérifiez-le, puis déposez-le à nouveau.')
                ->persistent()
                ->send();

            return;
        } finally {
            // accepté ou refusé, la zone est prête pour le fichier suivant
            $this->form->fill();
            $this->depots++;
        }

        Notification::make()
            ->status($rapport->rows_rejected > 0 ? 'warning' : 'success')
            ->title($rapport->rows_rejected > 0 ? 'Import terminé, des lignes sont à corriger' : 'Import terminé')
            ->body(Nombre::entier($rapport->rows_imported).' importée(s), '.Nombre::entier($rapport->rows_skipped).' déjà présente(s), '.Nombre::entier($rapport->rows_rejected).' rejetée(s).')
            ->send();
    }

    /**
     * @throws FichierRefuse|ValidationException
     */
    private function importerFichier(): ImportBatch
    {
        $fichier = $this->form->getState()['fichier'] ?? null;

        if (! $fichier instanceof TemporaryUploadedFile) {
            throw new FichierRefuse('Le fichier n\'a pas été reçu. Déposez-le à nouveau.');
        }

        try {
            return ImportHistorique::importer($this->utilisateur(), (string) $fichier->get(), $fichier->getClientOriginalName());
        } finally {
            $fichier->delete();
        }
    }

    public function exporterPeseesAction(): Action
    {
        return $this->actionExporter('exporterPesees', TypeHistorique::Pesees);
    }

    public function exporterRepasAction(): Action
    {
        return $this->actionExporter('exporterRepas', TypeHistorique::Repas);
    }

    public function exporterToursDeTailleAction(): Action
    {
        return $this->actionExporter('exporterToursDeTaille', TypeHistorique::ToursDeTaille);
    }

    public function exporterMassesGrassesAction(): Action
    {
        return $this->actionExporter('exporterMassesGrasses', TypeHistorique::MassesGrasses);
    }

    private function actionExporter(string $nom, TypeHistorique $type): Action
    {
        return Action::make($nom)
            ->label('Exporter les '.mb_strtolower($type->libelle()))
            ->icon(Heroicon::OutlinedArrowDownTray)
            ->action(function () use ($type): ?StreamedResponse {
                $csv = ExportHistorique::csv($this->utilisateur(), $type);

                if ($csv === null) {
                    Notification::make()->warning()->title('Rien à exporter')->body('Vous n\'avez encore rien enregistré : '.mb_strtolower($type->libelle()).'.')->send();

                    return null;
                }

                return response()->streamDownload(function () use ($csv): void {
                    echo $csv;
                }, $type->nomFichier(), ['Content-Type' => 'text/csv; charset=UTF-8']);
            });
    }

    /**
     * @return array<string, mixed>
     */
    protected function getViewData(): array
    {
        $rapport = ImportBatch::query()->latest('id')->first();

        return [
            'rapport' => $rapport,
            'rejets' => $rapport?->rejections()->orderBy('line_no')->limit(self::REJETS_AFFICHES)->get(),
        ];
    }

    private function utilisateur(): User
    {
        $utilisateur = Auth::user();
        abort_unless($utilisateur instanceof User, 403);

        return $utilisateur;
    }
}
