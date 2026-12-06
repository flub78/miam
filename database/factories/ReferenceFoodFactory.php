<?php

namespace Database\Factories;

use App\Models\ReferenceFood;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ReferenceFood>
 */
class ReferenceFoodFactory extends Factory
{
    /**
     * Entrée pour 100 g ; voir {@see self::parPiece()}.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'label' => ucfirst(fake()->unique()->words(3, true)),
            'kcal_per_100' => fake()->numberBetween(20, 600),
            'kcal_per_unit' => null,
            'unit_label' => null,
        ];
    }

    /**
     * Entrée par pièce ou portion.
     */
    public function parPiece(int $kcal = 100, string $unite = '1 pièce'): static
    {
        return $this->state(['kcal_per_100' => null, 'kcal_per_unit' => $kcal, 'unit_label' => $unite]);
    }
}
