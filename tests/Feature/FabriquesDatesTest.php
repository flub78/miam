<?php

namespace Tests\Feature;

use App\Models\AcquiredHabitChange;
use App\Models\Goal;
use App\Models\Meal;
use App\Models\Profile;
use App\Models\TrackingSettings;
use App\Models\WeighIn;
use Illuminate\Support\Carbon;
use Tests\TestCase;

/**
 * Les factories datent leurs lignes d'après l'horloge de l'application : un test qui la
 * fige (`Carbon::setTestNow`) n'obtient jamais de date postérieure à « maintenant »,
 * que la validation refuserait comme datée dans le futur.
 */
class FabriquesDatesTest extends TestCase
{
    public function test_les_dates_des_factories_suivent_l_horloge_figee(): void
    {
        Carbon::setTestNow('2020-06-15 12:00');
        $aujourdhui = '2020-06-15';

        $this->assertLessThanOrEqual('2020-06-15 12:00:00', Meal::factory()->make()->eaten_at->toDateTimeString());
        $this->assertLessThanOrEqual($aujourdhui, WeighIn::factory()->make()->measured_on->toDateString());
        $this->assertLessThanOrEqual($aujourdhui, Goal::factory()->make()->effective_from->toDateString());
        $this->assertLessThanOrEqual($aujourdhui, Profile::factory()->make()->start_date->toDateString());
        $this->assertLessThanOrEqual($aujourdhui, AcquiredHabitChange::factory()->make()->changed_on->toDateString());
        $this->assertGreaterThanOrEqual($aujourdhui, TrackingSettings::factory()->make()->next_review_on->toDateString());
        $this->assertLessThanOrEqual('2002-06-15', Profile::factory()->make()->birthdate->toDateString());
    }
}
