<?php

namespace Database\Factories;

use App\Models\CreativePodLineup;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<CreativePodLineup>
 */
class CreativePodLineupFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'description' => 'Lineup '.fake()->unique()->numberBetween(1, 99999),
        ];
    }
}
