<?php

namespace Database\Factories;

use App\Models\Meal;
use App\Models\MealItem;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<MealItem>
 */
class MealItemFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'meal_id' => Meal::factory(),
            'reference_food_id' => null,
            'label' => ucfirst(fake()->words(2, true)),
            'quantity' => fake()->numberBetween(20, 300),
            'unit' => 'g',
            'kcal' => fake()->numberBetween(20, 600),
        ];
    }
}
