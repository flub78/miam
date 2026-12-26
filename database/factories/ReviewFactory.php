<?php

namespace Database\Factories;

use App\Enums\DecisionBilan;
use App\Models\Review;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Review>
 */
class ReviewFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'reviewed_on' => '2026-11-01',
            'period_start' => '2026-10-11',
            'observed_slope_kg_per_week' => -0.4,
            'target_slope_kg_per_week' => -0.5,
            'decision' => DecisionBilan::Conserver,
            'conclusion' => fake()->sentence(),
            'next_review_on' => '2026-11-22',
        ];
    }
}
