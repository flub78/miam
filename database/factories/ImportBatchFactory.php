<?php

namespace Database\Factories;

use App\Enums\TypeHistorique;
use App\Models\ImportBatch;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ImportBatch>
 */
class ImportBatchFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'kind' => TypeHistorique::Pesees,
            'source_filename' => 'weight.csv',
            'rows_total' => 1,
            'rows_imported' => 1,
        ];
    }
}
