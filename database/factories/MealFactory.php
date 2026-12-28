<?php

namespace Database\Factories;

use App\Models\Meal;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Meal>
 */
class MealFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'eaten_at' => fake()->dateTimeBetween(now()->subMonths(2), now()),
            'moment' => fake()->randomElement(Meal::MOMENTS),
            'description' => fake()->sentence(),
            'estimated_kcal' => fake()->numberBetween(150, 1200),
            'context_tag' => null,
            'note' => null,
            'photo_paths' => null,
        ];
    }
}
