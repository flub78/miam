<?php

namespace Database\Factories;

use App\Models\HabitAnalysis;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<HabitAnalysis>
 */
class HabitAnalysisFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'body' => "## Freins identifiés\n\n- ".fake()->sentence()."\n",
        ];
    }
}
