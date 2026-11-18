<?php

namespace Database\Factories;

use App\Models\CreativePod;
use App\Models\CreativePodLineup;
use App\Models\CreativePodLineupPod;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<CreativePodLineupPod>
 */
class CreativePodLineupPodFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'creative_pod_lineup_id' => CreativePodLineup::factory(),
            'break_position' => 1,
            'sort_order' => 1,
            'creative_pod_id' => CreativePod::factory(),
        ];
    }
}
