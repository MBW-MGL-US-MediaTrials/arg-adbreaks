<?php

namespace Database\Factories;

use App\Models\CreativePodLineup;
use App\Models\PauseCreative;
use App\Models\TestCell;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<TestCell>
 */
class TestCellFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'key' => fake()->unique()->regexify('cell-[a-z0-9]{6}'),
            'label' => fake()->words(2, true),
            'pause_creative_id' => PauseCreative::factory(),
            'creative_pod_lineup_id' => CreativePodLineup::factory(),
        ];
    }
}
