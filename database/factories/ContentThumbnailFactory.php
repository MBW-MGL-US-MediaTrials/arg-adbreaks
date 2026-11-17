<?php

namespace Database\Factories;

use App\ApprovedContent;
use App\Models\ContentThumbnail;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ContentThumbnail>
 */
class ContentThumbnailFactory extends Factory
{
    /**
     * A candidate's file name only; the image itself is only needed when a test reads it.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $content = fake()->randomElement(ApprovedContent::cases());

        return [
            'content_id' => $content,
            'file' => $content->value.'/'.fake()->unique()->bothify('candidate-????????').'.jpg',
            'source_url' => null,
            'is_assigned' => false,
        ];
    }

    public function forContent(ApprovedContent $content): static
    {
        return $this->state(fn (): array => [
            'content_id' => $content,
            'file' => $content->value.'/'.fake()->unique()->bothify('candidate-????????').'.jpg',
        ]);
    }

    public function assigned(): static
    {
        return $this->state(fn (): array => ['is_assigned' => true]);
    }
}
