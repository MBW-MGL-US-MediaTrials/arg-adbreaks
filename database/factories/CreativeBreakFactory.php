<?php

namespace Database\Factories;

use App\Models\CreativeBreak;
use App\Models\MediaAsset;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<CreativeBreak>
 */
class CreativeBreakFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'media_asset_id' => MediaAsset::factory()->content(),
            'position' => 1,
            'at_seconds' => fake()->randomFloat(3, 1, 9),
        ];
    }
}
