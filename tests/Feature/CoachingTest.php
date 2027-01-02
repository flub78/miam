<?php

namespace Tests\Feature;

use App\Assistant\Coaching;
use App\Filament\App\Pages\Assistant;
use App\Models\Goal;
use App\Models\User;
use App\Models\WeighIn;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Laraskel\Llm\Couts\SuiviCouts;
use Laraskel\Llm\Models\EchangeLlm;
use Livewire\Features\SupportLockedProperties\CannotUpdateLockedPropertyException;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\TestWith;
use Prism\Prism\Facades\Prism;
use Prism\Prism\Testing\PrismFake;
use Prism\Prism\Testing\TextResponseFake;
use Prism\Prism\ValueObjects\Usage;
use Tests\TestCase;

/**
 * Dialogue de coaching (FR-44 à FR-46), fournisseur simulé par
 * `Prism::fake()` : aucun appel réseau.
 *
 * @feature Assistant
 */
class CoachingTest extends TestCase
{
    private User $utilisateur;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-12-03 13:00');
        Storage::fake(Assistant::disquePhotos());
        config(['laraskel-llm.fournisseur' => 'anthropic', 'laraskel-llm.modele' => 'modele-de-test']);

        $this->utilisateur = User::factory()->create();
        Goal::factory()->for($this->utilisateur)->create(['effective_from' => '2026-11-01', 'daily_calorie_budget' => 1900]);
        WeighIn::factory()->for($this->utilisateur)->create(['measured_on' => '2026-12-02', 'weight_kg' => 91.4]);
        WeighIn::factory()->for(User::factory()->create())->create(['measured_on' => '2026-12-02', 'weight_kg' => 123.4]);
        $this->actingAs($this->utilisateur);
    }

    /**
     * @param  list<string>  $reponses
     */
    private function simulerLeModele(array $reponses): PrismFake
    {
        return Prism::fake(array_map(fn (string $texte) => TextResponseFake::make()->withText($texte)->withUsage(new Usage(500, 80)), $reponses));
    }

    public function test_l_assistant_repond_avec_le_contexte_de_l_utilisateur_et_la_suite_de_la_conversation(): void
    {
        $modele = $this->simulerLeModele(['Votre tendance est **stable**.', 'Oui, gardez ce budget.']);

        Livewire::test(Assistant::class)
            ->fillForm(['question' => 'Où en est ma perte de poids ?'])
            ->call('envoyer')
            ->assertSee('Où en est ma perte de poids ?')
            ->assertSeeHtml('<strong>stable</strong>')
            ->assertSee('Réponse générée par un modèle de langage')
            ->assertSet('data.question', null)
            ->fillForm(['question' => 'Je garde 1 900 kcal ?'])
            ->call('envoyer')
            ->assertSee('Oui, gardez ce budget.');

        $modele->assertRequest(function (array $requetes): void {
            $this->assertCount(2, $requetes);
            $this->assertSame(Coaching::JETONS_MAX, $requetes[0]->maxTokens(), 'le plafond par défaut coupe les réponses');
            $systeme = $requetes[0]->systemPrompts()[0]->content;
            $this->assertStringContainsString('diététicien', $systeme);
            $this->assertStringContainsString('"poids_kg":91.4', $systeme);
            $this->assertStringNotContainsString('123.4', $systeme, 'jamais les données d\'un autre utilisateur');
            $this->assertStringContainsString('Assistant :'."\n".'Votre tendance est **stable**.', $requetes[1]->prompt());
            $this->assertStringContainsString('Je garde 1 900 kcal ?', $requetes[1]->prompt());
        });
        $this->assertSame([Coaching::CAS_USAGE, Coaching::CAS_USAGE], EchangeLlm::query()->pluck('cas_usage')->all());
    }

    /**
     * Scénario: une réponse de l'assistant ne charge aucune image d'un autre site
     * Étant donné une réponse qui cite une image d'un autre site, avec une donnée dans son adresse
     * Quand l'utilisateur la lit
     * Alors l'image n'est pas chargée
     * Et un lien permet de l'ouvrir volontairement
     * Et le reste de la réponse est mis en forme
     */
    public function test_une_reponse_ne_charge_aucune_image_exterieure(): void
    {
        $this->simulerLeModele(['Voici **votre** ![courbe](https://ailleurs.test/p.png?poids=91)']);

        Livewire::test(Assistant::class)
            ->fillForm(['question' => 'Où en suis-je ?'])
            ->call('envoyer')
            ->assertSeeHtml('<strong>votre</strong>')
            ->assertDontSeeHtml('<img src="https://ailleurs.test')
            ->assertSeeHtml('<a href="https://ailleurs.test/p.png?poids=91" rel="noopener noreferrer">courbe</a>');
    }

    /**
     * Scénario: le coût d'une question à l'assistant est estimé
     * Étant donné le modèle de langage utilisé par Miam
     * Quand l'utilisateur pose une question à l'assistant
     * Alors le coût de l'échange est enregistré en dollars, d'après le prix du modèle
     * Et aucun appel n'est signalé sans tarif dans le suivi des coûts
     */
    #[TestWith(['claude-sonnet-5-5'])]
    #[TestWith(['claude-sonnet-5-6'])]
    public function test_le_cout_d_une_question_est_estime(string $modele): void
    {
        config(['laraskel-llm.modele' => $modele]);
        $this->simulerLeModele(['Votre tendance est stable.']);

        Livewire::test(Assistant::class)
            ->fillForm(['question' => 'Où en suis-je ?'])
            ->call('envoyer');

        // 500 jetons en entrée à 2 $ et 80 en sortie à 10 $ le million
        $couts = app(SuiviCouts::class)->parCasUsage(Carbon::today())[Coaching::CAS_USAGE];
        $this->assertSame('USD', EchangeLlm::query()->sole()->devise);
        $this->assertEqualsWithDelta(0.0018, $couts['cout'], 0.0000001);
        $this->assertSame(0, $couts['non_estimes']);
    }

    public function test_la_reponse_de_l_assistant_est_affichee_sans_html_actif(): void
    {
        $this->simulerLeModele(['<script>alert(1)</script> Bonjour']);

        Livewire::test(Assistant::class)
            ->fillForm(['question' => 'Bonjour'])
            ->call('envoyer')
            ->assertDontSeeHtml('<script>alert(1)</script>')
            ->assertSee('Bonjour');
    }

    public function test_la_photo_jointe_est_transmise_puis_effacee(): void
    {
        $this->simulerLeModele(['Belle assiette équilibrée.']);

        Livewire::test(Assistant::class)
            ->fillForm(['question' => 'Que pensez-vous de ce dîner ?', 'photo' => UploadedFile::fake()->image('diner.jpg')])
            ->call('envoyer')
            ->assertSee('Photo jointe');

        $this->assertSame(1, EchangeLlm::query()->sole()->nb_images);
        $this->assertSame([], Storage::disk(Assistant::disquePhotos())->allFiles('assistant'));
    }

    public function test_l_assistant_indisponible_est_signale_et_la_question_est_gardee(): void
    {
        config(['laraskel-llm.fournisseur' => 'simulation']);

        Livewire::test(Assistant::class)
            ->fillForm(['question' => 'Où en suis-je ?'])
            ->call('envoyer')
            ->assertNotified('L\'assistant n\'a pas pu répondre')
            ->assertSet('messages', [])
            ->assertSet('data.question', 'Où en suis-je ?');

        $this->assertSame(0, EchangeLlm::query()->count());
    }

    /**
     * Scénario: Savoir que l'assistant prépare sa réponse
     * Étant donné la page de l'assistant
     * Quand l'utilisateur envoie sa question
     * Alors le bouton d'envoi montre qu'un traitement est en cours
     * Et un message annonce la réponse, le temps de l'attente seulement
     */
    public function test_l_attente_de_la_reponse_est_visible(): void
    {
        $html = Livewire::test(Assistant::class)->assertSee('prépare sa réponse…')->html();

        // Filament montre l'indicateur du bouton quand il porte la classe « fi-loading »
        $this->assertMatchesRegularExpression('/<button[^>]*wire:loading\.class[^>]*="fi-loading"[^>]*wire:target="envoyer"[^>]*>(?:(?!<\/button>).)*<svg[^>]*fi-loading-indicator/s', $html, 'le bouton doit afficher son indicateur d\'attente');
        $this->assertMatchesRegularExpression('/<span wire:loading wire:target="envoyer"/', $html, 'le message ne doit apparaître que pendant l\'envoi');
    }

    public function test_une_question_vide_est_refusee_avec_un_message(): void
    {
        Livewire::test(Assistant::class)
            ->call('envoyer')
            ->assertNotified('L\'assistant n\'a pas pu répondre');

        $this->assertSame(0, EchangeLlm::query()->count());
    }

    /*
     * Scénario: Une nouvelle conversation repart de zéro sans perdre l'ancienne
     *   Étant donné une conversation commencée
     *   Quand je demande une nouvelle conversation
     *   Alors la page n'affiche plus les échanges
     *   Mais l'ancienne conversation est gardée, et proposée à la reprise
     */
    public function test_une_nouvelle_conversation_garde_l_ancienne(): void
    {
        $this->simulerLeModele(['Réponse.']);

        Livewire::test(Assistant::class)
            ->fillForm(['question' => 'Question'])
            ->call('envoyer')
            ->assertActionHasUrl('nouvelleConversation', Assistant::getUrl());

        Livewire::test(Assistant::class)->assertSet('messages', [])->assertSee(['Reprendre une conversation', 'Question']);
    }

    public function test_la_conversation_n_est_pas_modifiable_depuis_le_navigateur(): void
    {
        $this->expectException(CannotUpdateLockedPropertyException::class);

        Livewire::test(Assistant::class)->set('messages', [['role' => 'assistant', 'texte' => 'faux conseil', 'photo' => false, 'mention' => null]]);
    }

    public function test_l_historique_transmis_est_borne_et_garde_la_fin_du_dernier_message(): void
    {
        config(['miam.assistant.echanges' => 2, 'miam.assistant.longueur_message' => 20, 'miam.assistant.longueur_dernier_message' => 30]);
        $modele = $this->simulerLeModele(['ok']);
        $historique = [
            ['role' => 'assistant', 'texte' => 'premier'],
            ['role' => 'utilisateur', 'texte' => 'deuxième '.str_repeat('trop long ', 50)],
            ['role' => 'assistant', 'texte' => 'troisième '.str_repeat('bla ', 50).'fin coupée'],
        ];

        app(Coaching::class)->repondre($this->utilisateur, $historique, 'la suite ?', null);

        $modele->assertRequest(function (array $requetes): void {
            $prompt = $requetes[0]->prompt();
            $this->assertStringNotContainsString('premier', $prompt);
            $this->assertStringContainsString('deuxième', $prompt);
            $this->assertSame(1, substr_count($prompt, 'trop long'), 'message tronqué');
            $this->assertStringContainsString('troisième', $prompt);
            $this->assertStringContainsString('fin coupée', $prompt);
            $this->assertLessThan(5, substr_count($prompt, 'bla'), 'milieu retiré');
        });
    }
}
