<?php

declare(strict_types=1);

namespace Tests\Feature\Console\Commands;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class SyncMediaCommandTest extends TestCase
{
    use RefreshDatabase;

    public function test_media_sync_reports_catalog_results(): void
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
                        'uri' => '/videos/100',
                        'name' => 'Episode',
                        'duration' => 1200,
                        'status' => 'available',
                        'modified_time' => '2026-11-05T12:00:00+00:00',
                    ]],
                ],
                'paging' => ['next' => null],
            ]),
            'api.vimeo.com/videos?*' => Http::response(['data' => [[
                'uri' => '/videos/100',
                'play' => [
                    'hls' => ['link' => 'https://player.vimeo.com/episode.m3u8'],
                    'progressive' => [
                        ['height' => 1080, 'rendition' => '1080p', 'link' => 'https://player.vimeo.com/episode.mp4'],
                    ],
                ],
            ]]]),
            'api.vimeo.com/users/1/projects/300?*' => Http::response([
                'uri' => '/users/1/projects/300',
                'name' => 'Creative',
            ]),
            'api.vimeo.com/users/1/projects/300/items*' => Http::response([
                'data' => [],
                'paging' => ['next' => null],
            ]),
        ]);

        $this->artisan('media:sync')
            ->expectsOutput('Scanned 1 Vimeo videos: 1 created, 0 updated, 0 unchanged, 0 missing.')
            ->assertSuccessful();
    }
}
