<?php

namespace Tests\Feature;

use App\Enums\TypeMesure;
use App\Filament\App\Resources\BodyMeasurements\Pages\ManageBodyMeasurements;
use App\Filament\App\Widgets\CourbeImc;
use App\Filament\App\Widgets\CourbePoids;
use App\Filament\App\Widgets\CourbeTourDeTaille;
use App\Models\BodyMeasurement;
use App\Models\Profile;
use App\Models\SuspensionPeriod;
use App\Models\User;
use App\Models\WeighIn;
use Illuminate\Support\Carbon;
use Laraskel\Charts\Palette;
use Laraskel\Charts\Widgets\Graphique;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Mensurations : saisie (FR-65, FR-66), courbe du tour de taille, rafraîchissement
 * (FR-32), suspensions grisées (FR-36), isolation (FR-5).
 */
class MensurationsTest extends TestCase
{
    private User $utilisateur;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-12-20 08:00');
        $this->utilisateur = User::factory()->create();
        $this->actingAs($this->utilisateur);
    }

    /**
     * @return array{labels: list<string>, datasets: list<array<string, mixed>>}
     */
    private function donnees(string $periode = 'tout'): array
    {
        $graphique = Livewire::test(CourbeTourDeTaille::class)->set('filter', $periode)->instance();

        return (fn () => $this->getCachedData())->call($graphique);
    }

    public function test_un_utilisateur_saisit_son_tour_de_taille_date_d_aujourd_hui_par_defaut(): void
    {
        $this->get('/app/mensurations')->assertOk()->assertSee('Mensurations');

        Livewire::test(ManageBodyMeasurements::class)
            ->mountAction('create')
            ->assertSchemaStateSet(['kind' => TypeMesure::TourDeTaille->value, 'measured_on' => '2026-12-20'], 'mountedActionSchema0')
            ->fillForm(['value' => 98.5, 'note' => 'à jeun'], 'mountedActionSchema0')
            ->callMountedAction()
            ->assertHasNoFormErrors()
            ->assertNotified()
            ->assertDispatched(Graphique::EVENEMENT_RAFRAICHIR)
            ->assertSee('98,5 cm');

        $mesure = BodyMeasurement::sole();
        $this->assertSame([$this->utilisateur->id, TypeMesure::TourDeTaille, '98.5', $this->utilisateur->id], [$mesure->user_id, $mesure->kind, $mesure->value, $mesure->created_by]);
    }

    public function test_les_bornes_et_le_message_suivent_la_mesure_choisie(): void
    {
        Livewire::test(ManageBodyMeasurements::class)
            ->callAction('create', data: ['kind' => TypeMesure::TourDeTaille->value, 'value' => 30])
            ->assertHasFormErrors(['value' => ['Indiquez un tour de taille entre 40 et 250 cm.']]);

        Livewire::test(ManageBodyMeasurements::class)
            ->callAction('create', data: ['kind' => TypeMesure::MasseGrasse->value, 'value' => 90])
            ->assertHasFormErrors(['value' => ['Indiquez une masse grasse entre 1 et 80 %.']]);

        Livewire::test(ManageBodyMeasurements::class)
            ->callAction('create', data: ['measured_on' => '2026-12-21', 'value' => null])
            ->assertHasFormErrors(['measured_on', 'value' => ['Indiquez un tour de taille entre 40 et 250 cm.']]);

        $this->assertSame(0, BodyMeasurement::count());

        Livewire::test(ManageBodyMeasurements::class)
            ->callAction('create', data: ['kind' => TypeMesure::MasseGrasse->value, 'value' => 30])
            ->assertHasNoFormErrors()
            ->assertSee('30,0 %');
    }

    public function test_une_mesure_se_corrige_et_se_supprime_mais_pas_celle_d_un_autre(): void
    {
        $mesure = BodyMeasurement::factory()->for($this->utilisateur)->create(['value' => 110]);
        $autre = BodyMeasurement::factory()->for(User::factory()->create())->create();

        Livewire::test(ManageBodyMeasurements::class)
            ->assertCanSeeTableRecords([$mesure])
            ->assertCanNotSeeTableRecords([$autre])
            ->callTableAction('edit', $mesure, data: ['value' => 101])
            ->assertHasNoTableActionErrors()
            ->assertDispatched(Graphique::EVENEMENT_RAFRAICHIR);
        $this->assertSame('101.0', $mesure->refresh()->value);

        Livewire::test(ManageBodyMeasurements::class)
            ->callTableAction('delete', $mesure)
            ->assertDispatched(Graphique::EVENEMENT_RAFRAICHIR);
        $this->assertModelMissing($mesure);
        $this->assertTrue($this->utilisateur->cannot('update', $autre));
    }

    public function test_la_courbe_montre_le_rapport_a_la_taille_et_le_repere(): void
    {
        Profile::factory()->for($this->utilisateur)->create(['height_cm' => 180]);
        SuspensionPeriod::factory()->for($this->utilisateur)->create(['starts_on' => '2026-12-14', 'ends_on' => '2026-12-16']);

        // deux mesures le 10 : la courbe prend leur moyenne
        foreach ([['2026-12-10', 98], ['2026-12-10', 100], ['2026-12-15', 90], ['2026-12-20', 81]] as [$date, $valeur]) {
            BodyMeasurement::factory()->for($this->utilisateur)->create(['measured_on' => $date, 'value' => $valeur]);
        }

        BodyMeasurement::factory()->for($this->utilisateur)->masseGrasse()->create(['measured_on' => '2026-12-12']);
        BodyMeasurement::factory()->for(User::factory()->create())->create(['measured_on' => '2026-12-11']);

        ['labels' => $jours, 'datasets' => [$rapport, $repere, $centimetres]] = $this->donnees();

        $this->assertSame(['10/12', '20/12'], [$jours[0], end($jours)]);
        $this->assertSame([0 => 0.55, 5 => 0.5, 10 => 0.45], array_filter($rapport['data'], fn (?float $valeur): bool => $valeur !== null));
        $this->assertSame([0 => 99.0, 5 => 90.0, 10 => 81.0], array_filter($centimetres['data'], fn (?float $valeur): bool => $valeur !== null));
        $this->assertSame('cm', $centimetres['unite']);
        $this->assertSame([0.5], array_values(array_unique($repere['data'])));
        $this->assertSame(Palette::NEUTRE, $rapport['pointBackgroundColor'][5]);
        $this->assertNotSame(Palette::NEUTRE, $rapport['pointBackgroundColor'][0]);
    }

    public function test_l_axe_montre_la_mesure_et_le_repere_sur_les_zones_de_risque(): void
    {
        Profile::factory()->for($this->utilisateur)->create(['height_cm' => 180]);
        BodyMeasurement::factory()->for($this->utilisateur)->create(['measured_on' => '2026-12-10', 'value' => 113.4]);

        $options = (fn () => $this->getOptions())->call(Livewire::test(CourbeTourDeTaille::class)->instance());

        $this->assertSame([0.48, 0.66], [$options['scales']['y']['min'], $options['scales']['y']['max']]);
        $this->assertSame(['mode' => 'index', 'intersect' => true], $options['interaction']);
        $this->assertEqualsWithDelta([86.4, 118.8], [$options['scales']['cm']['min'], $options['scales']['cm']['max']], 0.001);
        $this->assertSame(
            ['Sain (< 0,5)', 'Risque accru (0,5 à 0,6)', 'Risque élevé (≥ 0,6)'],
            array_column($options['plugins']['laraskel']['bandes'], 'libelle'),
        );
    }

    public function test_une_mesure_hors_de_la_periode_invite_a_l_elargir(): void
    {
        Profile::factory()->for($this->utilisateur)->create();
        BodyMeasurement::factory()->for($this->utilisateur)->create(['measured_on' => '2026-05-01']);
        WeighIn::factory()->for($this->utilisateur)->create(['measured_on' => '2026-05-01']);

        foreach ([CourbeTourDeTaille::class, CourbePoids::class, CourbeImc::class] as $courbe) {
            Livewire::test($courbe)->assertSee('Essayez une période plus longue')->set('filter', 'tout')->assertDontSee('Essayez une période plus longue');
        }
    }

    public function test_la_courbe_dit_quoi_saisir_sans_mesure_ou_sans_taille(): void
    {
        Livewire::test(CourbeTourDeTaille::class)->assertSee('Saisissez votre tour de taille dans « Mensurations »');

        BodyMeasurement::factory()->for($this->utilisateur)->create();

        Livewire::test(CourbeTourDeTaille::class)->assertSee('Renseignez votre taille dans « Mon profil »');
    }
}
