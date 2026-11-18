<?php

namespace Database\Factories;

use App\Models\CreativePod;
use App\Models\CreativePodCreative;
use App\Models\MediaAsset;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<CreativePodCreative>
 */
class CreativePodCreativeFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'creative_pod_id' => CreativePod::factory(),
            'sort_order' => 1,
            'creative_id' => MediaAsset::factory()->creative(),
        ];
    }
}
