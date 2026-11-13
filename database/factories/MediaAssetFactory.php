<?php

namespace Database\Factories;

use App\MediaAssetKind;
use App\Models\MediaAsset;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<MediaAsset>
 */
class MediaAssetFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'vimeo_video_id' => fake()->unique()->numberBetween(10000000, 9999999999),
            'kind' => MediaAssetKind::Content,
            'title' => fake()->sentence(3),
            'vimeo_name' => fake()->sentence(3),
            'vimeo_folder_path' => 'Content',
            'duration_seconds' => fake()->randomFloat(3, 10, 3600),
            'frame_rate' => fake()->randomElement([24, 25, 30, 60]),
            'vimeo_status' => 'available',
            'vimeo_modified_at' => now(),
            'is_active' => true,
            'is_missing_from_vimeo' => false,
        ];
    }

    public function content(): static
    {
        return $this->state(fn (): array => ['kind' => MediaAssetKind::Content]);
    }

    public function creative(): static
    {
        return $this->state(fn (): array => ['kind' => MediaAssetKind::Creative]);
    }
}
