<?php

namespace Database\Factories;

use App\Enums\ActivityLevel;
use App\Enums\Sex;
use App\Models\Profile;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Profile>
 */
class ProfileFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'birthdate' => fake()->dateTimeBetween(now()->subYears(70), now()->subYears(18))->format('Y-m-d'),
            'sex' => fake()->randomElement(Sex::cases()),
            'height_cm' => fake()->numberBetween(150, 195),
            'start_weight_kg' => fake()->randomFloat(1, 55, 120),
            'start_date' => fake()->dateTimeBetween(now()->subYear(), now())->format('Y-m-d'),
            'activity_level' => fake()->randomElement(ActivityLevel::cases()),
        ];
    }
}
