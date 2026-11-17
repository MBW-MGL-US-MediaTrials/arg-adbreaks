<?php

namespace Database\Factories;

use App\Models\CreativeBreakPod;
use App\Models\CreativePod;
use App\Models\MediaAsset;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<CreativeBreakPod>
 */
class CreativeBreakPodFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'media_asset_id' => MediaAsset::factory(),
            'break_position' => 1,
            'sort_order' => 1,
            'creative_pod_id' => CreativePod::factory(),
        ];
    }
}
