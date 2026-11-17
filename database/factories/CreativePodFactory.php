<?php

namespace Database\Factories;

use App\Models\CreativePod;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<CreativePod>
 */
class CreativePodFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'description' => 'Pod '.fake()->unique()->numberBetween(1, 99999),
        ];
    }
}
