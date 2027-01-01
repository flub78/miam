<?php

namespace Tests\Feature;

use App\Filament\Admin\Pages\TestEmail;
use App\Models\User;
use Filament\Facades\Filament;
use Illuminate\Mail\Transport\ArrayTransport;
use Illuminate\Support\Facades\Mail;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Symfony\Component\Mime\Email;
use Tests\TestCase;

/**
 * Test d'e-mail du panel d'administration (FR-76) : envoi, erreurs affichées,
 * pilote sans envoi réel, accès réservé.
 */
class TestEmailTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->actingAs(User::factory()->admin()->create());
        Filament::setCurrentPanel(Filament::getPanel('admin'));
    }

    private function envoyer(): Testable
    {
        return Livewire::test(TestEmail::class)
            ->fillForm(['destinataire' => 'camille@example.test', 'titre' => 'Essai été', 'corps' => "Bonjour,\nceci est un essai."])
            ->call('envoyer')
            ->assertHasNoFormErrors();
    }

    public function test_l_email_part_avec_le_titre_et_le_corps_saisis(): void
    {
        $transport = new ArrayTransport;
        Mail::extend('essai', fn (): ArrayTransport => $transport);
        config(['mail.default' => 'essai', 'mail.mailers.essai' => ['transport' => 'essai']]);

        $this->envoyer()->assertSee('E-mail envoyé à camille@example.test')->assertDontSee('Échec');

        $email = $transport->messages()->sole()->getOriginalMessage();
        $this->assertInstanceOf(Email::class, $email);
        $this->assertSame('camille@example.test', $email->getTo()[0]->getAddress());
        $this->assertSame('Essai été', $email->getSubject());
        $this->assertSame("Bonjour,\nceci est un essai.", $email->getTextBody());
    }

    public function test_le_message_d_erreur_du_serveur_est_affiche(): void
    {
        // port 1 : connexion refusée immédiatement
        config(['mail.default' => 'smtp', 'mail.mailers.smtp.host' => '127.0.0.1', 'mail.mailers.smtp.port' => 1]);

        $this->envoyer()
            ->assertSee(['Échec de l\'envoi à camille@example.test', 'Connection could not be established with host'])
            ->assertDontSee('E-mail envoyé');
    }

    public function test_une_messagerie_mal_reglee_est_signalee(): void
    {
        config(['mail.default' => 'inconnu']);

        $this->envoyer()->assertSee(['Échec de l\'envoi', 'Mailer [inconnu] is not defined.']);
    }

    public function test_un_pilote_qui_n_expedie_rien_n_est_pas_un_succes(): void
    {
        config(['mail.default' => 'log', 'mail.mailers.log.channel' => 'null']);

        $this->envoyer()->assertSee(['Aucun e-mail expédié', 'MAIL_MAILER'])->assertDontSee('E-mail envoyé');
    }

    public function test_les_trois_champs_sont_requis_et_l_adresse_verifiee(): void
    {
        Livewire::test(TestEmail::class)
            ->fillForm(['destinataire' => 'pas une adresse'])
            ->call('envoyer')
            ->assertHasFormErrors(['destinataire' => 'email', 'titre' => 'required', 'corps' => 'required'])
            ->assertSet('resultat', null);
    }

    /*
     * Scénario: L'e-mail d'essai est réservé aux administrateurs
     *   Étant donné un administrateur
     *   Alors le menu de l'administration mène à la page d'envoi, avec destinataire, titre et corps
     *   Mais un utilisateur ordinaire n'y a pas accès
     */
    public function test_la_page_est_au_menu_de_l_administration_et_reservee_aux_administrateurs(): void
    {
        $this->get('/admin/users')->assertOk()->assertSee('/admin/test-email');
        $this->get('/admin/test-email')->assertOk()->assertSee(['Destinataire', 'Titre', 'Corps']);

        $this->actingAs(User::factory()->create())->get('/admin/test-email')->assertForbidden();
    }
}
