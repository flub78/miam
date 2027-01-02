<?php

namespace App\Filament\App\Pages;

use App\Assistant\Coaching;
use App\Filament\App\Forms\BoutonPhoto;
use App\Models\Conversation;
use App\Models\ConversationMessage;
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
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;
use Laraskel\Llm\EchecLlm;
use Laraskel\Llm\ReponseLlm;
use Livewire\Attributes\Locked;

/**
 * Dialogue avec l'assistant diététicien (FR-44 à FR-46) : questions en texte,
 * avec une photo facultative ; l'assistant connaît le contexte de
 * l'utilisateur (FR-45).
 *
 * Chaque échange réussi est gardé dans une {@see Conversation} de l'utilisateur
 * (FR-86), qu'il poursuit en la rouvrant et gère dans la page {@see Conversations}.
 * Les messages ne sont pas modifiables depuis le navigateur. La photo
 * jointe n'est pas gardée : elle est effacée après une réponse ; après un échec, elle reste jointe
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

    /**
     * Conversation affichée, `null` tant qu'aucun échange n'a eu lieu.
     */
    #[Locked]
    public ?int $conversationId = null;

    /** @var array<string, mixed>|null */
    public ?array $data = [];

    public function mount(): void
    {
        self::effacerPhotos();
        $this->form->fill();

        if (request()->query('conversation') !== null) {
            $this->ouvrir(Conversation::query()->find(request()->integer('conversation')));
        }
    }

    public static function urlDe(Conversation $conversation): string
    {
        return self::getUrl(['conversation' => $conversation->id]);
    }

    /**
     * Affiche une conversation gardée ; `null` si elle n'existe pas ou plus, ou
     * appartient à un autre, ce que le message ne distingue pas.
     */
    private function ouvrir(?Conversation $conversation): void
    {
        if ($conversation === null) {
            Notification::make()->warning()->title('Conversation introuvable')->body('Elle a peut-être été supprimée. Vous pouvez en commencer une nouvelle.')->send();

            return;
        }

        $this->conversationId = $conversation->id;
        $this->messages = array_values($conversation->messages->map(fn (ConversationMessage $message): array => [
            'role' => $message->role, 'texte' => $message->body, 'photo' => $message->had_photo, 'mention' => $message->notice,
        ])->all());
    }

    public function getSubheading(): ?string
    {
        return $this->conversationId === null ? null : Conversation::query()->find($this->conversationId)?->title;
    }

    /**
     * Dernières conversations, proposées tant qu'aucune n'est ouverte.
     *
     * @return Collection<int, Conversation>
     */
    public function recentes(): Collection
    {
        return Conversation::query()->latest('updated_at')->latest('id')->limit(5)->get();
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

            // supprimée depuis un autre onglet : ne pas la recréer sans le dire
            if ($this->conversationId !== null && Conversation::query()->whereKey($this->conversationId)->doesntExist()) {
                $this->conversationId = null;
                $this->messages = [];

                throw new EchecLlm('Cette conversation a été supprimée. Envoyez à nouveau votre question pour en commencer une autre.');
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

        $question = trim((string) $etat['question']);
        $this->garder($question, $photo !== null, $reponse);
        $this->messages[] = ['role' => 'utilisateur', 'texte' => $question, 'photo' => $photo !== null, 'mention' => null];
        $this->messages[] = ['role' => 'assistant', 'texte' => $reponse->texte, 'photo' => false, 'mention' => $reponse->mentionTransparence()];
        $this->form->fill();
    }

    /**
     * Garde l'échange dans la conversation ouverte, ou en commence une, que l'adresse
     * de la page désigne alors : recharger la page la retrouve.
     */
    private function garder(string $question, bool $photo, ReponseLlm $reponse): void
    {
        $conversation = $this->conversationId === null ? null : Conversation::query()->find($this->conversationId);
        $conversation ??= Conversation::create(['title' => Conversation::titrePour($question)]);
        $conversation->ajouterEchange($question, $photo, $reponse->texte, $reponse->mentionTransparence());

        if ($this->conversationId !== $conversation->id) {
            $this->conversationId = $conversation->id;
            $this->js('history.replaceState(history.state, "", '.json_encode(self::urlDe($conversation)).')');
        }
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
                ->icon(Heroicon::OutlinedPlus)
                ->color('gray')
                ->visible(fn (): bool => $this->conversationId !== null)
                ->url(self::getUrl()),
            Action::make('mesConversations')
                ->label('Mes conversations')
                ->icon(Heroicon::OutlinedClock)
                ->color('gray')
                ->visible(fn (): bool => Conversation::query()->exists())
                ->url(Conversations::getUrl()),
        ];
    }
}
