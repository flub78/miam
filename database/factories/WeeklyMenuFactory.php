<?php

namespace Database\Factories;

use App\Models\User;
use App\Models\WeeklyMenu;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<WeeklyMenu>
 */
class WeeklyMenuFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'week_start' => now()->startOfWeek()->addWeeks(fake()->numberBetween(-4, 4))->toDateString(),
            'note' => null,
        ];
    }
}
