<?php

namespace App\Filament\Admin\Pages;

use BackedEnum;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Pages\Page;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Illuminate\Mail\Message;
use Illuminate\Support\Facades\Mail;
use Livewire\Attributes\Locked;
use Throwable;

/**
 * Test de la messagerie (FR-76) : envoie un e-mail et affiche le résultat, avec
 * les messages d'erreur du serveur. L'envoi est immédiat, sans file d'attente,
 * pour que l'échec soit connu.
 *
 * @property-read Schema $form
 */
class TestEmail extends Page
{
    /** Pilotes qui n'expédient rien : l'envoi « réussit » sans qu'aucun e-mail ne parte. */
    private const TRANSPORTS_SANS_ENVOI = ['log', 'array'];

    /** Attente maximale du serveur SMTP, en secondes : l'erreur doit s'afficher avant que le serveur web n'abandonne. */
    private const DELAI_SMTP = 15;

    protected static ?string $slug = 'test-email';

    protected static ?string $title = 'Test d\'e-mail';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedEnvelope;

    protected static ?string $navigationLabel = 'Test d\'e-mail';

    protected static ?int $navigationSort = 100;

    protected string $view = 'filament.admin.pages.test-email';

    /** @var array<string, mixed>|null */
    public ?array $data = [];

    /** @var array{couleur: string, titre: string, messages: list<string>}|null */
    #[Locked]
    public ?array $resultat = null;

    public function mount(): void
    {
        $this->form->fill();
    }

    public function form(Schema $schema): Schema
    {
        return $schema
            ->statePath('data')
            ->components([
                Section::make()
                    ->schema([
                        TextInput::make('destinataire')->label('Destinataire')->email()->required()->maxLength(255),
                        TextInput::make('titre')->label('Titre')->required()->maxLength(255),
                        Textarea::make('corps')->label('Corps')->rows(6)->required()->maxLength(10000),
                    ]),
            ]);
    }

    public function envoyer(): void
    {
        $this->resultat = null;
        ['destinataire' => $destinataire, 'titre' => $titre, 'corps' => $corps] = $this->form->getState();

        $pilote = (string) config('mail.default');
        $transport = config("mail.mailers.{$pilote}.transport");

        if ($transport === 'smtp') {
            config(["mail.mailers.{$pilote}.timeout" => self::DELAI_SMTP]);
        }

        try {
            Mail::raw($corps, fn (Message $message) => $message->to($destinataire)->subject($titre));
        } catch (Throwable $erreur) {
            report($erreur);
            $this->resultat = ['couleur' => 'danger', 'titre' => "Échec de l'envoi à {$destinataire}", 'messages' => self::messagesDErreur($erreur)];

            return;
        }

        $this->resultat = in_array($transport, self::TRANSPORTS_SANS_ENVOI, true)
            ? ['couleur' => 'warning', 'titre' => 'Aucun e-mail expédié', 'messages' => [
                "La messagerie est réglée sur « {$pilote} » (MAIL_MAILER), qui n'expédie rien"
                    .($transport === 'log' ? ' : le message est écrit dans le journal de l\'application.' : '.'),
                'Pour un envoi réel, réglez MAIL_MAILER et les autres variables MAIL_* du fichier .env.',
            ]]
            : ['couleur' => 'success', 'titre' => "E-mail envoyé à {$destinataire}", 'messages' => [
                "Le serveur de messagerie (« {$pilote} ») l'a accepté. S'il n'arrive pas, regardez dans les courriers indésirables.",
            ]];
    }

    /**
     * Messages de l'erreur et de celles qui l'ont causée, sans répétition.
     *
     * @return list<string>
     */
    private static function messagesDErreur(Throwable $erreur): array
    {
        $messages = [];

        for ($cause = $erreur; $cause !== null; $cause = $cause->getPrevious()) {
            $messages[] = trim($cause->getMessage()) ?: $cause::class;
        }

        return array_values(array_unique($messages));
    }
}
