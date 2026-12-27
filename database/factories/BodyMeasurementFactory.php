<?php

namespace Database\Factories;

use App\Enums\TypeMesure;
use App\Models\BodyMeasurement;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<BodyMeasurement>
 */
class BodyMeasurementFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'kind' => TypeMesure::TourDeTaille,
            'measured_on' => fake()->dateTimeBetween(now()->subMonths(3), now())->format('Y-m-d'),
            'value' => fake()->randomFloat(1, 75, 115),
            'note' => null,
        ];
    }

    public function masseGrasse(): static
    {
        return $this->state(fn (): array => [
            'kind' => TypeMesure::MasseGrasse,
            'value' => fake()->randomFloat(1, 15, 35),
        ]);
    }
}
