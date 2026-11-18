<?php

namespace Database\Factories;

use App\Models\MediaAsset;
use App\Models\MediaExperience;
use App\Models\TestCell;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<MediaExperience>
 */
class MediaExperienceFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'respondent_id' => fake()->uuid(),
            'content_vimeo_id' => fn (): string => (string) MediaAsset::factory()->content()->create()->vimeo_video_id,
            'test_cell_key' => fn (): string => TestCell::factory()->create()->test_cell_id,
        ];
    }
}
