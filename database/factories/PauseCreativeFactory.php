<?php

namespace Database\Factories;

use App\Models\PauseCreative;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<PauseCreative>
 */
class PauseCreativeFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $key = fake()->unique()->regexify('pause-[a-z]{8}');

        return [
            'key' => $key,
            'label' => fake()->words(3, true),
            'image_file' => "{$key}.png",
            'fill_color' => '#091125',
        ];
    }
}
