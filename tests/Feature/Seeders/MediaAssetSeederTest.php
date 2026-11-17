<?php

declare(strict_types=1);

namespace Tests\Feature\Seeders;

use App\ApprovedContent;
use App\Models\MediaAsset;
use App\Support\MediaAssetCatalogCsv;
use Database\Seeders\MediaAssetSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Tests\TestCase;

class MediaAssetSeederTest extends TestCase
{
    use RefreshDatabase;

    public function test_seeder_restores_the_catalog_written_by_the_dev_tools_without_calling_vimeo(): void
    {
        Http::preventStrayRequests();
        MediaAsset::factory()->content()->create([
            'vimeo_video_id' => 200,
            'title' => 'Episode, "one"',
            'vimeo_modified_at' => '2026-11-05 12:00:00',
            'duration_seconds' => '1800.500',
            'thumbnail_file' => '200.jpg',
            'content_id' => ApprovedContent::LoveIsBlind,
        ]);
        File::ensureDirectoryExists(dirname(app(MediaAssetCatalogCsv::class)->thumbnailPath('200.jpg')));
        File::put(app(MediaAssetCatalogCsv::class)->thumbnailPath('200.jpg'), 'thumbnail');
        MediaAsset::factory()->creative()->create(['vimeo_video_id' => 300, 'is_active' => false, 'is_missing_from_vimeo' => true]);
        $expected = MediaAsset::query()->orderBy('vimeo_video_id')->get()->map->only(MediaAssetCatalogCsv::Columns)->all();
        app(MediaAssetCatalogCsv::class)->write();
        MediaAsset::query()->delete();

        $this->seed(MediaAssetSeeder::class);
        $this->seed(MediaAssetSeeder::class);

        $restored = MediaAsset::query()->orderBy('vimeo_video_id')->get()->map->only(MediaAssetCatalogCsv::Columns)->all();
        $this->assertEquals($expected, $restored);
    }

    public function test_malformed_row_fails_with_its_file_and_line(): void
    {
        $this->writeCsv([
            '200,content,,Episode one,,Episode one,Content,1800,30,available,2026-11-05T12:00:00Z,1,0',
            '300,advert,,Creative,,Creative,Creative,30,,available,,1,0',
        ]);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('010_media_assets.csv line 3: kind must be one of: content, creative.');

        try {
            $this->seed(MediaAssetSeeder::class);
        } finally {
            $this->assertDatabaseCount('media_assets', 0);
        }
    }

    public function test_duplicate_vimeo_id_fails_with_both_lines(): void
    {
        $this->writeCsv([
            '200,content,,Episode one,,Episode one,Content,1800,30,available,,1,0',
            '200,content,,Episode one again,,Episode one,Content,1800,30,available,,1,0',
        ]);

        $this->expectExceptionMessage('010_media_assets.csv line 3: Vimeo video 200 is already listed on line 2.');

        $this->seed(MediaAssetSeeder::class);
    }

    public function test_non_positive_frame_rate_fails_with_its_file_and_line(): void
    {
        $this->writeCsv([
            '200,content,,Episode one,,Episode one,Content,1800,0,available,,1,0',
        ]);

        $this->expectExceptionMessage('010_media_assets.csv line 2: frame_rate must be empty or a positive number.');

        $this->seed(MediaAssetSeeder::class);
    }

    /**
     * @param  list<string>  $rows
     */
    #[DataProvider('invalidContentIds')]
    public function test_invalid_content_id_fails_with_its_file_and_line(array $rows, string $message): void
    {
        $this->writeCsv($rows);

        $this->expectExceptionMessage($message);

        $this->seed(MediaAssetSeeder::class);
    }

    /**
     * @return array<string, array{list<string>, string}>
     */
    public static function invalidContentIds(): array
    {
        return [
            'not approved' => [['200,content,stranger_things,Episode one,,Episode one,Content,1800,30,available,,1,0'], '010_media_assets.csv line 2: content_id stranger_things is not on the approved Content list.'],
            'on Creative' => [['300,creative,bridgerton,Spot,,Spot,Creative,30,,available,,1,0'], '010_media_assets.csv line 2: content_id must be empty for Creative.'],
            'mapped twice' => [[
                '200,content,bridgerton,Episode one,,Episode one,Content,1800,30,available,,1,0',
                '201,content,bridgerton,Episode two,,Episode two,Content,1800,30,available,,1,0',
            ], '010_media_assets.csv line 3: content_id bridgerton is already mapped on line 2.'],
        ];
    }

    public function test_reseeding_moves_a_content_id_between_assets_without_a_unique_collision(): void
    {
        $this->writeCsv([
            '200,content,,Episode one,,Episode one,Content,1800,30,available,,1,0',
            '201,content,bridgerton,Episode two,,Episode two,Content,1800,30,available,,1,0',
        ]);
        $this->seed(MediaAssetSeeder::class);
        $this->writeCsv([
            '200,content,bridgerton,Episode one,,Episode one,Content,1800,30,available,,1,0',
            '201,content,,Episode two,,Episode two,Content,1800,30,available,,1,0',
        ]);

        $this->seed(MediaAssetSeeder::class);

        $this->assertSame(200, MediaAsset::query()->where('content_id', ApprovedContent::Bridgerton)->sole()->vimeo_video_id);
    }

    #[DataProvider('invalidThumbnails')]
    public function test_invalid_thumbnail_fails_with_its_file_and_line(string $row, string $message): void
    {
        File::ensureDirectoryExists(dirname(app(MediaAssetCatalogCsv::class)->thumbnailPath('200.jpg')));
        File::put(app(MediaAssetCatalogCsv::class)->thumbnailPath('200.jpg'), 'thumbnail');
        $this->writeCsv([$row]);

        $this->expectExceptionMessage("010_media_assets.csv line 2: {$message}");

        $this->seed(MediaAssetSeeder::class);
    }

    /**
     * @return array<string, array{string, string}>
     */
    public static function invalidThumbnails(): array
    {
        return [
            'thumbnail on Creative' => ['200,creative,,Spot,200.jpg,Spot,Creative,30,,available,,1,0', 'thumbnail_file must be empty for Creative.'],
            'named for another video' => ['200,content,,Episode one,300.jpg,Episode one,Content,1800,30,available,,1,0', 'thumbnail_file must be 200 with one of the extensions jpg, png, webp.'],
            'file not committed' => ['200,content,,Episode one,200.png,Episode one,Content,1800,30,available,,1,0', 'thumbnail 200.png is not in the resources/images/content-thumbnails folder.'],
        ];
    }

    /**
     * @param  list<string>  $rows
     */
    private function writeCsv(array $rows): void
    {
        File::ensureDirectoryExists($this->seedDataPath);
        File::put(
            $this->seedDataPath.'/'.MediaAssetCatalogCsv::FileName,
            implode(',', MediaAssetCatalogCsv::Columns)."\n".implode("\n", $rows)."\n",
        );
    }
}
