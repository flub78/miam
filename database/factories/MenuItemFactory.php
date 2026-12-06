<?php

namespace Database\Factories;

use App\Models\Meal;
use App\Models\MenuItem;
use App\Models\WeeklyMenu;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<MenuItem>
 */
class MenuItemFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'weekly_menu_id' => WeeklyMenu::factory(),
            'day' => fake()->numberBetween(1, 7),
            'moment' => fake()->randomElement(Meal::MOMENTS),
            'description' => ucfirst(fake()->words(4, true)),
            'indicative_kcal' => fake()->numberBetween(150, 800),
            'is_free_meal' => false,
        ];
    }

    /**
     * Repas libre de la semaine (FR-53) : pas de calories.
     */
    public function libre(): static
    {
        return $this->state(['description' => 'Repas libre', 'indicative_kcal' => null, 'is_free_meal' => true]);
    }
}
