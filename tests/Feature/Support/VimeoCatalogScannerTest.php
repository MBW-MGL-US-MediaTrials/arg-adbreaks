<?php

declare(strict_types=1);

namespace Tests\Feature\Support;

use App\MediaAssetKind;
use App\Support\VimeoCatalogScanner;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use RuntimeException;
use Tests\TestCase;

class VimeoCatalogScannerTest extends TestCase
{
    public function test_scans_paged_and_nested_folders_and_selects_the_highest_mp4_rendition_and_frame_rate(): void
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
                'name' => 'Approved shows',
            ]),
            'api.vimeo.com/users/1/projects/100/items*' => Http::sequence()
                ->push([
                    'data' => [
                        ['type' => 'video', 'video' => $this->video(11, 'Episode')],
                        ['type' => 'folder', 'folder' => ['uri' => '/users/1/projects/200', 'name' => 'Creative']],
                    ],
                    'paging' => ['next' => 'https://api.vimeo.com/users/1/projects/100/items?page=2'],
                ])
                ->push([
                    'data' => [
                        ['type' => 'video', 'video' => $this->video(12, 'Second episode')],
                    ],
                    'paging' => ['next' => null],
                ]),
            'api.vimeo.com/users/1/projects/200/items*' => Http::response([
                'data' => [
                    ['type' => 'video', 'video' => $this->video(13, 'Episode excerpt')],
                ],
                'paging' => ['next' => null],
            ]),
            'api.vimeo.com/users/1/projects/300?*' => Http::response([
                'uri' => '/users/1/projects/300',
                'name' => 'Research media',
            ]),
            'api.vimeo.com/users/1/projects/300/items*' => Http::response([
                'data' => [['type' => 'video', 'video' => $this->video(14, 'Creative spot')]],
                'paging' => ['next' => null],
            ]),
            'api.vimeo.com/videos/11*' => Http::response([
                'play' => [
                    'hls' => ['link' => 'https://player.vimeo.com/episode.m3u8'],
                    'progressive' => [
                        ['height' => 360, 'rendition' => '360p', 'fps' => 30, 'link' => 'https://player.vimeo.com/episode-360.mp4'],
                        ['height' => 1080, 'rendition' => '1080p', 'fps' => 60, 'link' => 'https://player.vimeo.com/episode-1080.mp4'],
                        ['height' => 720, 'rendition' => '720p', 'fps' => 60, 'link' => 'https://player.vimeo.com/episode-720.mp4'],
                    ],
                ],
            ]),
            'api.vimeo.com/videos/12*' => Http::response(['play' => ['hls' => ['link' => 'https://player.vimeo.com/second.m3u8']]]),
            'api.vimeo.com/videos/13*' => Http::response(['play' => ['progressive' => [
                ['height' => 720, 'rendition' => '720p', 'fps' => 23.976, 'link' => 'https://player.vimeo.com/excerpt-720.mp4'],
            ]]]),
            'api.vimeo.com/videos/14*' => Http::response(['play' => ['hls' => ['link' => 'https://player.vimeo.com/creative.m3u8']]]),
        ]);

        $catalog = app(VimeoCatalogScanner::class)->scan();

        $this->assertSame([
            [
                'kind' => MediaAssetKind::Content,
                'vimeo_video_id' => 11,
                'name' => 'Episode',
                'folders' => ['Approved shows'],
                'duration_seconds' => 1200,
                'frame_rate' => 60.0,
                'status' => 'available',
                'modified_time' => '2026-11-05T12:00:00+00:00',
                'hls_url' => 'https://player.vimeo.com/episode.m3u8',
                'mp4_url' => 'https://player.vimeo.com/episode-1080.mp4',
                'mp4_resolution' => '1080p',
            ],
            [
                'kind' => MediaAssetKind::Content,
                'vimeo_video_id' => 13,
                'name' => 'Episode excerpt',
                'folders' => ['Approved shows', 'Creative'],
                'duration_seconds' => 30,
                'frame_rate' => 23.976,
                'status' => 'available',
                'modified_time' => '2026-11-05T12:00:00+00:00',
                'hls_url' => null,
                'mp4_url' => 'https://player.vimeo.com/excerpt-720.mp4',
                'mp4_resolution' => '720p',
            ],
            [
                'kind' => MediaAssetKind::Content,
                'vimeo_video_id' => 12,
                'name' => 'Second episode',
                'folders' => ['Approved shows'],
                'duration_seconds' => 1200,
                'frame_rate' => null,
                'status' => 'available',
                'modified_time' => '2026-11-05T12:00:00+00:00',
                'hls_url' => 'https://player.vimeo.com/second.m3u8',
                'mp4_url' => null,
                'mp4_resolution' => null,
            ],
            [
                'kind' => MediaAssetKind::Creative,
                'vimeo_video_id' => 14,
                'name' => 'Creative spot',
                'folders' => ['Research media'],
                'duration_seconds' => 30,
                'frame_rate' => null,
                'status' => 'available',
                'modified_time' => '2026-11-05T12:00:00+00:00',
                'hls_url' => 'https://player.vimeo.com/creative.m3u8',
                'mp4_url' => null,
                'mp4_resolution' => null,
            ],
        ], $catalog);
        Http::assertSentCount(10);
        Http::assertSent(fn (Request $request): bool => $request->url() === 'https://api.vimeo.com/videos/11?fields=play');
    }

    public function test_missing_playback_renditions_return_null_sources(): void
    {
        config([
            'services.vimeo.access_token' => 'test-token',
            'services.vimeo.content_folder_uri' => '/users/1/projects/100',
            'services.vimeo.creative_folder_uri' => '/users/1/projects/300',
        ]);
        Http::preventStrayRequests();
        Http::fake([
            'api.vimeo.com/users/1/projects/100?*' => Http::response(['uri' => '/users/1/projects/100', 'name' => 'Study Media']),
            'api.vimeo.com/users/1/projects/100/items*' => Http::response([
                'data' => [['type' => 'video', 'video' => $this->video(21, 'Still processing')]],
                'paging' => ['next' => null],
            ]),
            'api.vimeo.com/videos/21*' => Http::response(['play' => ['progressive' => []]]),
            'api.vimeo.com/users/1/projects/300?*' => Http::response(['uri' => '/users/1/projects/300', 'name' => 'Creative']),
            'api.vimeo.com/users/1/projects/300/items*' => Http::response([
                'data' => [],
                'paging' => ['next' => null],
            ]),
        ]);

        $catalog = app(VimeoCatalogScanner::class)->scan();

        $this->assertNull($catalog[0]['hls_url']);
        $this->assertNull($catalog[0]['mp4_url']);
        $this->assertNull($catalog[0]['mp4_resolution']);
        $this->assertNull($catalog[0]['frame_rate']);
    }

    public function test_missing_content_folder_configuration_fails_explicitly(): void
    {
        config([
            'services.vimeo.access_token' => 'test-token',
            'services.vimeo.content_folder_uri' => null,
            'services.vimeo.creative_folder_uri' => '/users/1/projects/300',
        ]);
        Http::preventStrayRequests();

        try {
            app(VimeoCatalogScanner::class)->scan();
            $this->fail('A missing Vimeo Content folder must stop the scan.');
        } catch (RuntimeException $exception) {
            $this->assertSame('VIMEO_CONTENT_FOLDER_URI is not set.', $exception->getMessage());
        }

        Http::assertNothingSent();
    }

    public function test_identical_content_and_creative_roots_are_rejected(): void
    {
        config([
            'services.vimeo.content_folder_uri' => '/users/1/projects/100',
            'services.vimeo.creative_folder_uri' => '/users/1/projects/100',
        ]);
        Http::preventStrayRequests();
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('Vimeo Content and Creative folder URIs must be different.');

        app(VimeoCatalogScanner::class)->scan();
    }

    public function test_missing_pagination_metadata_is_not_treated_as_an_empty_folder(): void
    {
        config([
            'services.vimeo.access_token' => 'test-token',
            'services.vimeo.content_folder_uri' => '/users/1/projects/100',
            'services.vimeo.creative_folder_uri' => '/users/1/projects/300',
        ]);
        Http::preventStrayRequests();
        Http::fake([
            'api.vimeo.com/users/1/projects/100?*' => Http::response(['uri' => '/users/1/projects/100', 'name' => 'Content']),
            'api.vimeo.com/users/1/projects/100/items*' => Http::response(['data' => []]),
        ]);
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('Vimeo folder /users/1/projects/100 did not return a valid paginated item list.');

        app(VimeoCatalogScanner::class)->scan();
    }

    public function test_a_video_in_both_roots_is_rejected_instead_of_arbitrarily_classified(): void
    {
        config([
            'services.vimeo.access_token' => 'test-token',
            'services.vimeo.content_folder_uri' => '/users/1/projects/100',
            'services.vimeo.creative_folder_uri' => '/users/1/projects/300',
        ]);
        Http::preventStrayRequests();
        Http::fake([
            'api.vimeo.com/users/1/projects/100?*' => Http::response(['uri' => '/users/1/projects/100', 'name' => 'Content']),
            'api.vimeo.com/users/1/projects/300?*' => Http::response(['uri' => '/users/1/projects/300', 'name' => 'Creative']),
            'api.vimeo.com/users/1/projects/100/items*' => Http::response([
                'data' => [['type' => 'video', 'video' => $this->video(21, 'Shared video')]],
                'paging' => ['next' => null],
            ]),
            'api.vimeo.com/users/1/projects/300/items*' => Http::response([
                'data' => [['type' => 'video', 'video' => $this->video(21, 'Shared video')]],
                'paging' => ['next' => null],
            ]),
            'api.vimeo.com/videos/21*' => Http::response(['play' => []]),
        ]);
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('Vimeo video 21 appears more than once in the configured catalog folders.');

        app(VimeoCatalogScanner::class)->scan();
    }

    /**
     * @return array{uri: string, name: string, duration: int, status: string, modified_time: string}
     */
    private function video(int $id, string $name): array
    {
        return [
            'uri' => "/videos/{$id}",
            'name' => $name,
            'duration' => in_array($id, [13, 14], true) ? 30 : 1200,
            'status' => 'available',
            'modified_time' => '2026-11-05T12:00:00+00:00',
        ];
    }
}
