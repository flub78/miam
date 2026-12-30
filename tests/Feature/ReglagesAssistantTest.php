<?php

namespace Tests\Feature;

use App\Filament\App\Pages\Assistant;
use App\Models\User;
use Filament\Facades\Filament;
use Laraskel\Llm\Models\EchangeLlm;
use Laraskel\Settings\ConfigurationEffective;
use Laraskel\Settings\Filament\Pages\PageParametres;
use Livewire\Livewire;
use Prism\Prism\Facades\Prism;
use Prism\Prism\Testing\PrismFake;
use Prism\Prism\Testing\TextResponseFake;
use Prism\Prism\ValueObjects\Usage;
use Tests\TestCase;

/**
 * Réglages de l'assistant dans la page Configuration du panel d'administration.
 *
 * @feature Réglages de l'assistant à l'écran
 */
class ReglagesAssistantTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config(['laraskel-llm.fournisseur' => 'anthropic', 'laraskel-llm.modele' => 'claude-sonnet-5-5']);
        $this->actingAs(User::factory()->admin()->create());
    }

    /**
     * @param  array<string, mixed>  $valeurs  par clé de paramètre
     */
    private function regler(array $valeurs): void
    {
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        Livewire::test(PageParametres::class)
            ->fillForm(array_combine(array_map(PageParametres::champ(...), array_keys($valeurs)), $valeurs))
            ->call('soumettre')
            ->assertHasNoFormErrors();
        Filament::setCurrentPanel(Filament::getPanel('app'));
    }

    private function simulerLeModele(): PrismFake
    {
        return Prism::fake(array_fill(0, 3, TextResponseFake::make()->withText('Réponse')->withUsage(new Usage(1_000_000, 100_000))));
    }

    /**
     * Scénario: L'administrateur trouve les réglages de l'assistant
     *   Étant donné un administrateur
     *   Quand il ouvre la configuration
     *   Alors un même onglet présente les réglages du modèle et ceux des données transmises
     *   Et aucun réglage n'est signalé comme ignoré ou contraire à sa déclaration
     */
    public function test_l_onglet_de_l_assistant_reunit_ses_reglages(): void
    {
        $this->get('/admin/configuration')->assertOk()
            ->assertSee(['Assistant LLM', 'Tarifs par million de jetons', 'claude-sonnet-5-5', 'Derniers repas transmis', 'Un menu de semaine'])
            ->assertDontSee('contraire à la déclaration');

        $this->assertSame([], app(ConfigurationEffective::class)->problemes());
    }

    /**
     * Scénario: Un utilisateur ordinaire n'accède pas à la configuration
     *   Étant donné un utilisateur qui n'est pas administrateur
     *   Quand il demande la configuration
     *   Alors l'accès lui est refusé
     */
    public function test_la_configuration_est_refusee_a_un_utilisateur_ordinaire(): void
    {
        $this->actingAs(User::factory()->create())->get('/admin/configuration')->assertForbidden();
    }

    /**
     * Scénario: Un tarif modifié à l'écran chiffre la question suivante
     *   Étant donné un modèle dont le tarif est fourni avec l'application
     *   Quand l'administrateur le remplace par 3 dollars en entrée et 15 en sortie par million de jetons
     *   Et qu'il pose une question d'un million de jetons en entrée et cent mille en sortie
     *   Alors elle est chiffrée à 4,50 dollars
     */
    public function test_un_tarif_modifie_a_l_ecran_chiffre_la_question_suivante(): void
    {
        $this->simulerLeModele();
        $this->regler(['laraskel-llm.tarifs' => [['cle' => 'claude-sonnet-5-5', 'colonnes' => ['entree' => '3', 'sortie' => '15']]]]);

        Livewire::test(Assistant::class)->fillForm(['question' => 'Où en suis-je ?'])->call('envoyer')->assertSee('Réponse');

        $this->assertEqualsWithDelta(4.5, (float) EchangeLlm::query()->sole()->cout_estime, 0.000001);
    }

    /**
     * Scénario: Le volume transmis à l'assistant se règle à l'écran
     *   Étant donné une conversation déjà commencée
     *   Quand l'administrateur règle à zéro le nombre de messages précédents repris
     *   Et qu'une nouvelle question est posée
     *   Alors les messages précédents ne sont plus transmis au modèle
     */
    public function test_le_nombre_de_messages_repris_se_regle_a_l_ecran(): void
    {
        $modele = $this->simulerLeModele();
        $page = Livewire::test(Assistant::class)->fillForm(['question' => 'Première question'])->call('envoyer')
            ->fillForm(['question' => 'Deuxième question'])->call('envoyer');

        $this->regler(['miam.assistant.echanges' => '0']);
        $page->fillForm(['question' => 'Troisième question'])->call('envoyer');

        $modele->assertRequest(function (array $requetes): void {
            $this->assertStringContainsString('Première question', $requetes[1]->prompt());
            $this->assertStringContainsString('Troisième question', $requetes[2]->prompt());
            $this->assertStringNotContainsString('Première question', $requetes[2]->prompt());
        });
    }
}
