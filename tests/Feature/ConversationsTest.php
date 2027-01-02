<?php

namespace Tests\Feature;

use App\Filament\App\Pages\Assistant;
use App\Filament\App\Pages\Conversations;
use App\Models\Conversation;
use App\Models\ConversationMessage;
use App\Models\User;
use Filament\Actions\Testing\TestAction;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Laraskel\Llm\Models\EchangeLlm;
use Livewire\Livewire;
use Prism\Prism\Facades\Prism;
use Prism\Prism\Testing\PrismFake;
use Prism\Prism\Testing\TextResponseFake;
use Prism\Prism\ValueObjects\Usage;
use Tests\TestCase;

/**
 * Conversations gardées avec l'assistant (FR-86), fournisseur simulé.
 *
 * @feature Assistant
 */
class ConversationsTest extends TestCase
{
    private User $utilisateur;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2027-01-02 13:00');
        Storage::fake(Assistant::disquePhotos());
        config(['laraskel-llm.fournisseur' => 'anthropic', 'laraskel-llm.modele' => 'modele-de-test']);
        $this->utilisateur = User::factory()->create();
        $this->actingAs($this->utilisateur);
    }

    private function simuler(string ...$reponses): PrismFake
    {
        return Prism::fake(array_map(fn (string $texte) => TextResponseFake::make()->withText($texte)->withUsage(new Usage(500, 80)), array_values($reponses)));
    }

    private function conversation(string $titre, string $message = 'Bonjour', ?User $de = null): Conversation
    {
        $conversation = Conversation::factory()->for($de ?? $this->utilisateur)->create(['title' => $titre]);
        ConversationMessage::factory()->for($conversation)->create(['body' => $message]);

        return $conversation;
    }

    /*
     * Scénario: Reprendre une conversation un autre jour
     *   Étant donné une question avec photo posée à l'assistant, puis la page quittée
     *   Quand je rouvre cette conversation le lendemain
     *   Alors je retrouve la question, la réponse et la mention d'une photo
     *   Et ma question suivante tient compte du début et rejoint la même conversation
     */
    public function test_une_conversation_se_reprend(): void
    {
        $modele = $this->simuler('Votre **tendance** est stable.', 'Oui.');
        Livewire::test(Assistant::class)
            ->fillForm(['question' => "Où en est\nma perte de poids ?", 'photo' => UploadedFile::fake()->image('assiette.jpg')])
            ->call('envoyer');

        $conversation = Conversation::query()->sole();
        $this->assertSame('Où en est ma perte de poids ?', $conversation->title);

        $this->travelTo('2027-01-03 09:00');
        Livewire::withQueryParams(['conversation' => $conversation->id])->test(Assistant::class)
            ->assertSee(['ma perte de poids ?', 'Photo jointe', 'Réponse générée par un modèle de langage'])
            ->assertSeeHtml('<strong>tendance</strong>')
            ->assertDontSee('Reprendre une conversation')
            ->fillForm(['question' => 'Je continue ?'])
            ->call('envoyer');

        $this->assertSame(4, $conversation->messages()->count());
        $this->assertSame('2027-01-03', $conversation->refresh()->updated_at->toDateString());
        $modele->assertRequest(fn (array $requetes) => $this->assertStringContainsString('Votre **tendance** est stable.', $requetes[1]->prompt()));
    }

    /*
     * Scénario: Une question sans réponse ne laisse pas de conversation
     *   Étant donné un assistant indisponible
     *   Quand je pose une question
     *   Alors aucune conversation n'est gardée
     */
    public function test_un_echec_ne_garde_rien(): void
    {
        config(['laraskel-llm.fournisseur' => 'simulation']);
        Livewire::test(Assistant::class)->fillForm(['question' => 'Bonjour'])->call('envoyer')->assertNotified('L\'assistant n\'a pas pu répondre');

        $this->assertSame(0, Conversation::query()->count());
    }

    /*
     * Scénario: Les conversations d'un autre restent invisibles
     *   Étant donné la conversation d'une autre personne, et moi administrateur
     *   Quand j'ouvre ma liste, la page de l'assistant ou l'adresse de cette conversation
     *   Alors je n'en vois rien, comme si elle n'existait pas
     *   Et tout supprimer ne l'efface pas
     */
    public function test_les_conversations_d_un_autre_sont_invisibles(): void
    {
        $sienne = $this->conversation('Sujet privé', 'Secret médical');
        $admin = User::factory()->admin()->create();
        $this->actingAs($admin);
        $mienne = $this->conversation('La mienne', de: $admin);

        Livewire::test(Conversations::class)->assertCanSeeTableRecords([$mienne])->assertCanNotSeeTableRecords([$sienne]);
        Livewire::test(Assistant::class)->assertSee('La mienne')->assertDontSee('Sujet privé');
        Livewire::withQueryParams(['conversation' => $sienne->id])->test(Assistant::class)
            ->assertNotified('Conversation introuvable')
            ->assertDontSee(['Sujet privé', 'Secret médical'])
            ->assertSet('messages', []);

        Livewire::test(Conversations::class)->callAction('toutSupprimer')->assertNotified('Conversations supprimées : 1');
        $this->assertSame([$sienne->id], Conversation::query()->withoutGlobalScopes()->pluck('id')->all());
        $this->assertSame(1, ConversationMessage::query()->count());
    }

    /*
     * Scénario: Renommer puis supprimer une conversation
     *   Étant donné deux conversations
     *   Quand j'en renomme une, puis la supprime
     *   Alors son nouveau titre apparaît sans changer la date du dernier échange
     *   Et elle disparaît avec ses messages, l'autre restant intacte
     */
    public function test_une_conversation_se_renomme_et_se_supprime(): void
    {
        $une = $this->conversation('Première');
        $autre = $this->conversation('Seconde');
        $this->travel(2)->days();

        $page = Livewire::test(Conversations::class)
            ->callAction(TestAction::make('renommer')->table($une), ['title' => ''])
            ->assertHasFormErrors(['title'])
            ->unmountAction()
            ->callAction(TestAction::make('renommer')->table($une), ['title' => 'Plateau de janvier'])
            ->assertNotified('Conversation renommée')
            ->assertSee('Plateau de janvier');
        $this->assertSame('2027-01-02', $une->refresh()->updated_at->toDateString());

        $page->callAction(TestAction::make('delete')->table($une))->assertNotified('Conversation supprimée')->assertCanNotSeeTableRecords([$une]);
        $this->assertSame([$autre->id], ConversationMessage::query()->pluck('conversation_id')->all());
    }

    /*
     * Scénario: Une conversation supprimée ailleurs n'est pas recréée en silence
     *   Étant donné une conversation ouverte, supprimée depuis un autre onglet
     *   Quand j'y pose une question
     *   Alors on me dit qu'elle est supprimée, et ma question est gardée
     *   Quand je l'envoie à nouveau
     *   Alors une nouvelle conversation commence
     */
    public function test_une_conversation_supprimee_ailleurs_est_signalee(): void
    {
        $modele = $this->simuler('Réponse.');
        $conversation = $this->conversation('Ancienne', 'Vieux message');
        $page = Livewire::withQueryParams(['conversation' => $conversation->id])->test(Assistant::class)->assertSee('Vieux message');
        $conversation->delete();

        $page->fillForm(['question' => 'Et maintenant ?'])->call('envoyer')
            ->assertNotified('L\'assistant n\'a pas pu répondre')
            ->assertSet('data.question', 'Et maintenant ?');
        $modele->assertCallCount(0);

        $page->call('envoyer')->assertSee('Réponse.');
        $this->assertSame('Et maintenant ?', Conversation::query()->sole()->title);
    }

    /*
     * Scénario: Le journal technique ne garde pas le texte des réponses
     *   Étant donné une question posée à l'assistant
     *   Alors le journal lu par l'administrateur indique l'échange et son volume
     *   Mais pas le texte de la réponse, qui survivrait à la suppression de la conversation
     */
    public function test_le_journal_technique_ne_garde_pas_la_reponse(): void
    {
        $this->simuler('Conseil personnel.');
        Livewire::test(Assistant::class)->fillForm(['question' => 'Bonjour'])->call('envoyer');

        $echange = EchangeLlm::query()->sole();
        $this->assertSame(80, $echange->jetons_sortie);
        $this->assertNull($echange->extrait_reponse);
    }

    /*
     * Scénario: Supprimer un compte efface ses conversations
     *   Étant donné un compte avec une conversation
     *   Quand le compte est supprimé
     *   Alors ni la conversation ni ses messages ne subsistent
     */
    public function test_supprimer_un_compte_efface_ses_conversations(): void
    {
        $this->conversation('À effacer');
        $this->utilisateur->delete();

        $this->assertSame([0, 0], [Conversation::query()->withoutGlobalScopes()->count(), ConversationMessage::query()->count()]);
    }
}
