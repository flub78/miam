<?php

namespace App\Filament\App\Pages;

use App\Assistant\Coaching;
use App\Filament\App\Forms\BoutonPhoto;
use App\Models\User;
use App\Services\PhotoPrivee;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Textarea;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;
use Laraskel\Llm\EchecLlm;
use Livewire\Attributes\Locked;

/**
 * Dialogue avec l'assistant diététicien (FR-44 à FR-46) : questions en texte,
 * avec une photo facultative ; l'assistant connaît le contexte de
 * l'utilisateur (FR-45).
 *
 * La conversation vit dans la page, le temps de la visite : elle n'est pas
 * enregistrée en base (données de santé ; les décisions se consignent dans le
 * journal de suivi) et n'est pas modifiable depuis le navigateur. La photo
 * jointe est effacée après une réponse ; après un échec, elle reste jointe
 * pour réessayer, et les restes d'une visite abandonnée sont effacés à la
 * suivante.
 *
 * @property-read Schema $form
 */
class Assistant extends Page
{
    protected static ?string $slug = 'assistant';

    protected static ?string $title = 'Assistant';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedChatBubbleLeftRight;

    protected static ?string $navigationLabel = 'Assistant';

    protected static ?int $navigationSort = 2;

    protected string $view = 'filament.app.pages.assistant';

    /**
     * Messages de la conversation, du plus ancien au plus récent.
     *
     * @var list<array{role: string, texte: string, photo: bool, mention: ?string}>
     */
    #[Locked]
    public array $messages = [];

    /** @var array<string, mixed>|null */
    public ?array $data = [];

    public function mount(): void
    {
        self::effacerPhotos();
        $this->form->fill();
    }

    /**
     * Disque des photos jointes à une question (`miam.assistant.disque_photos`).
     */
    public static function disquePhotos(): string
    {
        return (string) config('miam.assistant.disque_photos', 'local');
    }

    /**
     * Dossier des photos jointes par l'utilisateur connecté.
     */
    public static function dossierPhotos(): string
    {
        return 'assistant/'.Auth::id();
    }

    public function form(Schema $schema): Schema
    {
        return $schema
            ->statePath('data')
            ->components([
                Textarea::make('question')
                    ->label('Votre question')
                    ->placeholder('Ex. : ma perte ralentit depuis deux semaines, que faut-il en penser ?')
                    ->rows(3)
                    ->maxLength(2000),
                FileUpload::make('photo')
                    ->label('Photo (facultative)')
                    ->aboveContent(BoutonPhoto::make())
                    ->image()
                    ->disk(fn (): string => self::disquePhotos())
                    ->directory(fn (): string => self::dossierPhotos())
                    ->visibility('private')
                    ->maxSize((int) config('laraskel-llm.images.taille_max_ko', 5120))
                    ->preventFilePathTampering(allowFilePathUsing: fn (string $file): bool => PhotoPrivee::estDans($file, self::dossierPhotos()))
                    ->helperText('Une assiette, une étiquette… Elle est transmise à l\'assistant puis effacée.'),
            ]);
    }

    /**
     * Envoie la question (et la photo) à l'assistant et ajoute l'échange à la
     * conversation ; en cas d'échec, la question et la photo restent jointes
     * pour réessayer.
     */
    public function envoyer(Coaching $coaching): void
    {
        $etat = $this->form->getState();
        $photo = collect(is_array($etat['photo'] ?? null) ? $etat['photo'] : [$etat['photo'] ?? null])->first(fn (mixed $fichier): bool => is_string($fichier) && $fichier !== '');
        $utilisateur = Auth::user();

        try {
            if (! $utilisateur instanceof User) {
                throw new EchecLlm('Session expirée : reconnectez-vous pour dialoguer avec l\'assistant.');
            }

            // la règle du champ l'a déjà vérifié ; jamais de fichier d'autrui, même par un autre chemin
            if ($photo !== null && ! PhotoPrivee::estDans($photo, self::dossierPhotos())) {
                throw new EchecLlm('Photo non reconnue : retirez-la et joignez-la à nouveau.');
            }

            $reponse = $coaching->repondre(
                $utilisateur,
                array_map(fn (array $message): array => ['role' => $message['role'], 'texte' => $message['texte']], $this->messages),
                (string) ($etat['question'] ?? ''),
                $photo !== null ? Storage::disk(self::disquePhotos())->path($photo) : null,
            );
        } catch (EchecLlm $echec) {
            Notification::make()->danger()->title('L\'assistant n\'a pas pu répondre')->body($echec->getMessage())->persistent()->send();

            return;
        }

        if ($photo !== null) {
            Storage::disk(self::disquePhotos())->delete($photo);
        }

        $this->messages[] = ['role' => 'utilisateur', 'texte' => trim((string) $etat['question']), 'photo' => $photo !== null, 'mention' => null];
        $this->messages[] = ['role' => 'assistant', 'texte' => $reponse->texte, 'photo' => false, 'mention' => $reponse->mentionTransparence()];
        $this->form->fill();
    }

    /**
     * Efface les photos jointes restées d'un envoi abandonné.
     */
    private static function effacerPhotos(): void
    {
        if (Auth::id() !== null) {
            Storage::disk(self::disquePhotos())->deleteDirectory(self::dossierPhotos());
        }
    }

    /**
     * @return list<Action>
     */
    protected function getHeaderActions(): array
    {
        return [
            Action::make('nouvelleConversation')
                ->label('Nouvelle conversation')
                ->icon(Heroicon::OutlinedArrowPath)
                ->color('gray')
                ->visible(fn (): bool => $this->messages !== [])
                ->requiresConfirmation()
                ->modalDescription('La conversation en cours est effacée ; elle n\'est enregistrée nulle part.')
                ->action(function (): void {
                    $this->messages = [];
                    self::effacerPhotos();
                    $this->form->fill();
                }),
        ];
    }
}
