<?php

declare(strict_types=1);

namespace Tests\Feature\Seeders;

use App\Models\MediaAsset;
use Database\Seeders\MediaAssetSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class MediaAssetSeederTest extends TestCase
{
    use RefreshDatabase;

    public function test_media_asset_seeder_imports_the_vimeo_catalog(): void
    {
        config([
            'services.vimeo.access_token' => 'test-token',
            'services.vimeo.content_folder_uri' => '/users/1/projects/100',
            'services.vimeo.creative_folder_uri' => '/users/1/projects/300',
        ]);
        Http::preventStrayRequests();
        Http::fake([
            'api.vimeo.com/users/1/projects/100?*' => Http::response([
                'uri' => '/users/1/projects/100',
                'name' => 'Study Media',
            ]),
            'api.vimeo.com/users/1/projects/100/items*' => Http::response([
                'data' => [
                    ['type' => 'folder', 'folder' => ['uri' => '/users/1/projects/200', 'name' => 'Content']],
                ],
                'paging' => ['next' => null],
            ]),
            'api.vimeo.com/users/1/projects/200/items*' => Http::response([
                'data' => [
                    ['type' => 'video', 'video' => [
                        'uri' => '/videos/200',
                        'name' => 'Seeded episode',
                        'duration' => 1800,
                        'status' => 'available',
                        'modified_time' => '2026-11-05T12:00:00+00:00',
                    ]],
                ],
                'paging' => ['next' => null],
            ]),
            'api.vimeo.com/videos/200*' => Http::response([
                'play' => [
                    'hls' => ['link' => 'https://player.vimeo.com/seeded.m3u8'],
                    'progressive' => [
                        ['height' => 1080, 'rendition' => '1080p', 'link' => 'https://player.vimeo.com/seeded.mp4'],
                    ],
                ],
            ]),
            'api.vimeo.com/users/1/projects/300?*' => Http::response([
                'uri' => '/users/1/projects/300',
                'name' => 'Creative',
            ]),
            'api.vimeo.com/users/1/projects/300/items*' => Http::response([
                'data' => [],
                'paging' => ['next' => null],
            ]),
        ]);

        $this->seed(MediaAssetSeeder::class);

        $this->assertSame('Seeded episode', MediaAsset::query()->where('vimeo_video_id', 200)->sole()->title);
    }
}
