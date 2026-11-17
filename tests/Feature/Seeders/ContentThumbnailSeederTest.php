<?php

declare(strict_types=1);

namespace Tests\Feature\Seeders;

use App\Support\ContentThumbnailCsv;
use Database\Seeders\ContentThumbnailSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use RuntimeException;
use Tests\TestCase;

class ContentThumbnailSeederTest extends TestCase
{
    use RefreshDatabase;

    public function test_seeder_restores_the_candidates_and_their_assignment_repeatably(): void
    {
        $this->putImage('bridgerton/tmdb-one.jpg');
        $this->putImage('bridgerton/tmdb-two.jpg');
        $this->writeCsv([
            'bridgerton,bridgerton/tmdb-one.jpg,https://image.tmdb.org/t/p/original/one.jpg,0',
            'bridgerton,bridgerton/tmdb-two.jpg,,1',
        ]);

        $this->seed(ContentThumbnailSeeder::class);
        $this->seed(ContentThumbnailSeeder::class);

        $this->assertDatabaseCount('content_thumbnails', 2);
        $this->assertDatabaseHas('content_thumbnails', ['file' => 'bridgerton/tmdb-one.jpg', 'source_url' => 'https://image.tmdb.org/t/p/original/one.jpg', 'is_assigned' => false]);
        $this->assertDatabaseHas('content_thumbnails', ['file' => 'bridgerton/tmdb-two.jpg', 'source_url' => null, 'is_assigned' => true]);
    }

    public function test_two_assigned_thumbnails_for_one_content_fail_with_the_file_and_line(): void
    {
        $this->putImage('bridgerton/tmdb-one.jpg');
        $this->putImage('bridgerton/tmdb-two.jpg');
        $this->writeCsv([
            'bridgerton,bridgerton/tmdb-one.jpg,,1',
            'bridgerton,bridgerton/tmdb-two.jpg,,1',
        ]);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('015_content_thumbnails.csv line 3: bridgerton has more than one assigned thumbnail.');

        try {
            $this->seed(ContentThumbnailSeeder::class);
        } finally {
            $this->assertDatabaseCount('content_thumbnails', 0);
        }
    }

    public function test_content_with_no_assigned_thumbnail_fails_with_the_file_and_line_and_keeps_the_existing_rows(): void
    {
        $this->putImage('bridgerton/tmdb-one.jpg');
        $this->putImage('fool_me_once/tmdb-two.jpg');
        $this->writeCsv(['bridgerton,bridgerton/tmdb-one.jpg,,1']);
        $this->seed(ContentThumbnailSeeder::class);
        $this->writeCsv([
            'bridgerton,bridgerton/tmdb-one.jpg,,1',
            'fool_me_once,fool_me_once/tmdb-two.jpg,,0',
        ]);

        $this->expectExceptionMessage('015_content_thumbnails.csv line 3: fool_me_once has candidates but none is assigned.');

        try {
            $this->seed(ContentThumbnailSeeder::class);
        } finally {
            $this->assertDatabaseCount('content_thumbnails', 1);
        }
    }

    public function test_a_missing_image_fails_with_the_file_and_line(): void
    {
        $this->writeCsv(['bridgerton,bridgerton/tmdb-one.jpg,,1']);

        $this->expectExceptionMessage('015_content_thumbnails.csv line 2: image bridgerton/tmdb-one.jpg is not in the');

        $this->seed(ContentThumbnailSeeder::class);
    }

    private function putImage(string $file): void
    {
        $path = app(ContentThumbnailCsv::class)->imagePath($file);
        File::ensureDirectoryExists(dirname($path));
        File::put($path, 'image');
    }

    /**
     * @param  list<string>  $rows
     */
    private function writeCsv(array $rows): void
    {
        $path = app(ContentThumbnailCsv::class)->path();
        File::ensureDirectoryExists(dirname($path));
        File::put($path, implode(',', ContentThumbnailCsv::Columns)."\n".implode("\n", $rows)."\n");
    }
}
