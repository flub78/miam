<?php

namespace App\Filament\App\Pages;

use App\Assistant\Coaching;
use App\Models\User;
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

/**
 * Dialogue avec l'assistant diététicien (FR-44 à FR-46) : questions en texte,
 * avec une photo facultative ; l'assistant connaît le contexte de
 * l'utilisateur (FR-45).
 *
 * La conversation vit dans la page, le temps de la visite : elle n'est pas
 * enregistrée en base (données de santé ; les décisions se consignent dans le
 * journal de suivi). La photo jointe est effacée après l'envoi.
 *
 * @property-read Schema $form
 */
class Assistant extends Page
{
    /**
     * Disque et dossier temporaire des photos jointes à une question.
     */
    public const DISQUE_PHOTOS = 'local';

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
    public array $messages = [];

    /** @var array<string, mixed>|null */
    public ?array $data = [];

    public function mount(): void
    {
        $this->form->fill();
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
                    ->image()
                    ->disk(self::DISQUE_PHOTOS)
                    ->directory(fn (): string => 'assistant/'.Auth::id())
                    ->visibility('private')
                    ->maxSize((int) config('laraskel-llm.images.taille_max_ko', 5120))
                    ->helperText('Une assiette, une étiquette… Elle est transmise à l\'assistant puis effacée.'),
            ]);
    }

    /**
     * Envoie la question (et la photo) à l'assistant et ajoute l'échange à la
     * conversation ; en cas d'échec, la question reste dans le champ.
     */
    public function envoyer(Coaching $coaching): void
    {
        $etat = $this->form->getState();
        $photo = is_string($etat['photo'] ?? null) && $etat['photo'] !== '' ? $etat['photo'] : null;
        $utilisateur = Auth::user();

        try {
            if (! $utilisateur instanceof User) {
                throw new EchecLlm('Session expirée : reconnectez-vous pour dialoguer avec l\'assistant.');
            }

            $reponse = $coaching->repondre(
                $utilisateur,
                array_map(fn (array $message): array => ['role' => $message['role'], 'texte' => $message['texte']], $this->messages),
                (string) ($etat['question'] ?? ''),
                $photo !== null ? Storage::disk(self::DISQUE_PHOTOS)->path($photo) : null,
            );
        } catch (EchecLlm $echec) {
            Notification::make()->danger()->title('L\'assistant n\'a pas pu répondre')->body($echec->getMessage())->persistent()->send();

            return;
        } finally {
            if ($photo !== null) {
                Storage::disk(self::DISQUE_PHOTOS)->delete($photo);
            }
        }

        $this->messages[] = ['role' => 'utilisateur', 'texte' => trim((string) $etat['question']), 'photo' => $photo !== null, 'mention' => null];
        $this->messages[] = ['role' => 'assistant', 'texte' => $reponse->texte, 'photo' => false, 'mention' => $reponse->mentionTransparence()];
        $this->form->fill();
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
                }),
        ];
    }
}
