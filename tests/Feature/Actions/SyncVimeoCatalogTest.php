<?php

declare(strict_types=1);

namespace Tests\Feature\Actions;

use App\Actions\SyncVimeoCatalog;
use App\ApprovedContent;
use App\MediaAssetKind;
use App\Models\MediaAsset;
use App\Support\MediaAssetCatalogCsv;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use RuntimeException;
use Tests\TestCase;

class SyncVimeoCatalogTest extends TestCase
{
    use RefreshDatabase;

    public function test_sync_creates_assets_with_vimeo_identity_and_normalized_sources(): void
    {
        $this->configureVimeo();
        Http::preventStrayRequests();
        $this->fakeCatalog(
            [$this->folder('/users/1/projects/200', 'Episodes')],
            [$this->video(11, 'Episode')],
            [11 => $this->playback('episode')],
        );

        $report = app(SyncVimeoCatalog::class)();

        $this->assertSame([
            'scanned' => 1,
            'created' => 1,
            'updated' => 0,
            'unchanged' => 0,
            'missing' => 0,
        ], $report);
        $asset = MediaAsset::query()->where('vimeo_video_id', 11)->sole();
        $this->assertSame(MediaAssetKind::Content, $asset->kind);
        $this->assertSame('Episode', $asset->title);
        $this->assertSame('Episode', $asset->vimeo_name);
        $this->assertSame('Content / Episodes', $asset->vimeo_folder_path);
        $this->assertSame('60.000', $asset->frame_rate);
        $this->assertTrue($asset->is_active);
        $this->assertFalse($asset->is_missing_from_vimeo);
        $this->assertSame([
            'hls' => 'https://player.vimeo.com/episode.m3u8',
            'mp4' => 'https://player.vimeo.com/episode-1080.mp4',
        ], $asset->sources->pluck('url', 'source_key')->all());
        $this->assertSame(2, $asset->sources()->count());
    }

    public function test_resync_updates_vimeo_fields_and_sources_but_preserves_app_owned_fields(): void
    {
        $this->configureVimeo();
        Http::preventStrayRequests();
        Http::fake([
            'api.vimeo.com/users/1/projects/100?*' => Http::sequence()
                ->push($this->root())
                ->push($this->root()),
            'api.vimeo.com/users/1/projects/100/items*' => Http::sequence()
                ->push($this->items([$this->folder('/users/1/projects/200', 'Episodes')]))
                ->push($this->items([])),
            'api.vimeo.com/users/1/projects/300?*' => Http::response($this->root(300, 'Creative')),
            'api.vimeo.com/users/1/projects/300/items*' => Http::sequence()
                ->push($this->items([]))
                ->push($this->items([$this->folder('/users/1/projects/200', 'Episodes')])),
            'api.vimeo.com/users/1/projects/200/items*' => Http::sequence()
                ->push($this->items([$this->video(12, 'Episode')]))
                ->push($this->items([$this->video(12, 'Renamed episode', duration: 1800)])),
            'api.vimeo.com/videos?*' => Http::sequence()
                ->push(['data' => [['uri' => '/videos/12', 'play' => $this->playback('episode')]]])
                ->push(['data' => [['uri' => '/videos/12', 'play' => $this->playback('renamed-episode', mp4Height: 720)]]]),
        ]);

        app(SyncVimeoCatalog::class)();
        $asset = MediaAsset::query()->where('vimeo_video_id', 12)->sole();
        $asset->update(['title' => 'Curated title', 'is_active' => false]);

        $report = app(SyncVimeoCatalog::class)();

        $this->assertSame(1, $report['updated']);
        $asset->refresh();
        $this->assertSame('Curated title', $asset->title);
        $this->assertFalse($asset->is_active);
        $this->assertSame('Renamed episode', $asset->vimeo_name);
        $this->assertSame(MediaAssetKind::Creative, $asset->kind);
        $this->assertSame('Creative / Episodes', $asset->vimeo_folder_path);
        $this->assertSame('1800.000', $asset->duration_seconds);
        $this->assertSame([
            'hls' => 'https://player.vimeo.com/renamed-episode.m3u8',
            'mp4' => 'https://player.vimeo.com/renamed-episode-720.mp4',
        ], $asset->sources->pluck('url', 'source_key')->all());
        $this->assertSame('720p', $asset->sources->firstWhere('source_key', 'mp4')->resolution);
    }

    public function test_content_moved_to_the_creative_folder_loses_its_thumbnail_and_content_id_and_the_catalog_still_restores(): void
    {
        $this->configureVimeo();
        $catalogCsv = app(MediaAssetCatalogCsv::class);
        File::ensureDirectoryExists(dirname($catalogCsv->thumbnailPath('16.jpg')));
        File::put($catalogCsv->thumbnailPath('16.jpg'), 'poster');
        $asset = MediaAsset::factory()->content()->create(['vimeo_video_id' => 16, 'thumbnail_file' => '16.jpg', 'content_id' => ApprovedContent::Bridgerton]);
        Http::preventStrayRequests();
        Http::fake([
            'api.vimeo.com/users/1/projects/100?*' => Http::response($this->root()),
            'api.vimeo.com/users/1/projects/100/items*' => Http::response($this->items([])),
            'api.vimeo.com/users/1/projects/300?*' => Http::response($this->root(300, 'Creative')),
            'api.vimeo.com/users/1/projects/300/items*' => Http::response($this->items([$this->video(16, 'Now a Creative')])),
            'api.vimeo.com/videos?*' => Http::response(['data' => [['uri' => '/videos/16', 'play' => $this->playback('creative')]]]),
        ]);

        app(SyncVimeoCatalog::class)();

        $this->assertSame(MediaAssetKind::Creative, $asset->refresh()->kind);
        $this->assertNull($asset->thumbnail_file);
        $this->assertNull($asset->content_id);
        $this->assertFileDoesNotExist($catalogCsv->thumbnailPath('16.jpg'));
        $this->assertNull(collect($catalogCsv->read())->firstWhere('vimeo_video_id', 16)['thumbnail_file']);
    }

    public function test_videos_missing_from_a_successful_scan_are_flagged_and_not_deleted(): void
    {
        $this->configureVimeo();
        $asset = MediaAsset::factory()->create(['vimeo_video_id' => 13]);
        $asset->sources()->create([
            'source_key' => 'hls',
            'url' => 'https://player.vimeo.com/retained.m3u8',
            'mime_type' => 'application/x-mpegURL',
            'resolution' => 'adaptive',
            'is_default' => true,
            'sort_order' => 10,
        ]);
        Http::preventStrayRequests();
        Http::fake([
            'api.vimeo.com/users/1/projects/100?*' => Http::response($this->root()),
            'api.vimeo.com/users/1/projects/100/items*' => Http::response($this->items([])),
            'api.vimeo.com/users/1/projects/300?*' => Http::response($this->root(300, 'Creative')),
            'api.vimeo.com/users/1/projects/300/items*' => Http::response($this->items([])),
        ]);

        $report = app(SyncVimeoCatalog::class)();

        $this->assertSame(1, $report['missing']);
        $this->assertModelExists($asset);
        $this->assertTrue($asset->refresh()->is_missing_from_vimeo);
        $this->assertDatabaseHas('media_sources', [
            'media_asset_id' => $asset->id,
            'url' => 'https://player.vimeo.com/retained.m3u8',
        ]);
    }

    public function test_mp4_becomes_the_default_source_when_hls_is_no_longer_available(): void
    {
        $this->configureVimeo();
        $asset = MediaAsset::factory()->create(['vimeo_video_id' => 15]);
        $asset->sources()->create([
            'source_key' => 'hls',
            'url' => 'https://player.vimeo.com/episode.m3u8',
            'mime_type' => 'application/x-mpegURL',
            'resolution' => 'adaptive',
            'is_default' => true,
            'sort_order' => 10,
        ]);
        $asset->sources()->create([
            'source_key' => 'mp4',
            'url' => 'https://player.vimeo.com/episode.mp4',
            'mime_type' => 'video/mp4',
            'resolution' => '1080p',
            'is_default' => false,
            'sort_order' => 20,
        ]);
        Http::preventStrayRequests();
        $this->fakeCatalog(
            [$this->folder('/users/1/projects/200', 'Episodes')],
            [$this->video(15, 'Episode')],
            [15 => [
                'progressive' => [
                    ['height' => 720, 'rendition' => '720p', 'link' => 'https://player.vimeo.com/episode-720.mp4'],
                ],
            ]],
        );

        app(SyncVimeoCatalog::class)();

        $this->assertDatabaseMissing('media_sources', [
            'media_asset_id' => $asset->id,
            'source_key' => 'hls',
        ]);
        $this->assertDatabaseHas('media_sources', [
            'media_asset_id' => $asset->id,
            'source_key' => 'mp4',
            'url' => 'https://player.vimeo.com/episode-720.mp4',
            'is_default' => true,
        ]);
    }

    public function test_a_failed_discovery_does_not_flag_existing_assets_as_missing(): void
    {
        $this->configureVimeo();
        $asset = MediaAsset::factory()->create(['vimeo_video_id' => 14]);
        Http::preventStrayRequests();
        Http::fake([
            'api.vimeo.com/users/1/projects/100?*' => Http::sequence()
                ->push(['error' => 'Temporary failure'], 503)
                ->push(['error' => 'Temporary failure'], 503)
                ->push(['error' => 'Temporary failure'], 503),
        ]);

        try {
            app(SyncVimeoCatalog::class)();
            $this->fail('A failed discovery must be reported.');
        } catch (RuntimeException $exception) {
            $this->assertStringContainsString('Vimeo API request failed', $exception->getMessage());
        }

        $this->assertFalse($asset->refresh()->is_missing_from_vimeo);
    }

    public function test_a_malformed_second_root_does_not_change_either_catalog_kind(): void
    {
        $this->configureVimeo();
        $content = MediaAsset::factory()->content()->create([
            'vimeo_video_id' => 18,
            'vimeo_name' => 'Original content',
        ]);
        $creative = MediaAsset::factory()->creative()->create(['vimeo_video_id' => 19]);
        Http::preventStrayRequests();
        Http::fake([
            'api.vimeo.com/users/1/projects/100?*' => Http::response($this->root()),
            'api.vimeo.com/users/1/projects/100/items*' => Http::response($this->items([$this->video(18, 'Changed upstream')])),
            'api.vimeo.com/users/1/projects/300?*' => Http::response($this->root(300, 'Creative')),
            'api.vimeo.com/users/1/projects/300/items*' => Http::response(['data' => null, 'paging' => ['next' => null]]),
        ]);

        try {
            app(SyncVimeoCatalog::class)();
            $this->fail('Both catalog folders must be discovered successfully.');
        } catch (RuntimeException $exception) {
            $this->assertSame('Vimeo folder /users/1/projects/300 did not return a valid paginated item list.', $exception->getMessage());
        }

        $this->assertSame('Original content', $content->refresh()->vimeo_name);
        $this->assertFalse($content->is_missing_from_vimeo);
        $this->assertFalse($creative->refresh()->is_missing_from_vimeo);
    }

    public function test_missing_creative_folder_configuration_fails_before_discovery(): void
    {
        $this->configureVimeo();
        config(['services.vimeo.creative_folder_uri' => null]);
        Http::preventStrayRequests();

        try {
            app(SyncVimeoCatalog::class)();
            $this->fail('A missing Creative folder must stop the sync.');
        } catch (RuntimeException $exception) {
            $this->assertSame('VIMEO_CREATIVE_FOLDER_URI is not set.', $exception->getMessage());
        }

        Http::assertNothingSent();
    }

    private function configureVimeo(): void
    {
        config([
            'services.vimeo.access_token' => 'test-token',
            'services.vimeo.content_folder_uri' => '/users/1/projects/100',
            'services.vimeo.creative_folder_uri' => '/users/1/projects/300',
        ]);
    }

    /**
     * @param  list<array<string, mixed>>  $rootItems
     * @param  list<array<string, mixed>>  $nestedItems
     * @param  array<int, array<string, mixed>>  $playbacks
     */
    private function fakeCatalog(array $rootItems, array $nestedItems, array $playbacks): void
    {
        $responses = [
            'api.vimeo.com/users/1/projects/100?*' => Http::response($this->root()),
            'api.vimeo.com/users/1/projects/100/items*' => Http::response($this->items($rootItems)),
            'api.vimeo.com/users/1/projects/200/items*' => Http::response($this->items($nestedItems)),
            'api.vimeo.com/users/1/projects/300?*' => Http::response($this->root(300, 'Creative')),
            'api.vimeo.com/users/1/projects/300/items*' => Http::response($this->items([])),
        ];

        $responses['api.vimeo.com/videos?*'] = Http::response(['data' => array_map(
            fn (int $id, array $playback): array => ['uri' => "/videos/{$id}", 'play' => $playback],
            array_keys($playbacks),
            array_values($playbacks),
        )]);

        Http::fake($responses);
    }

    /**
     * @return array{uri: string, name: string}
     */
    private function root(int $id = 100, string $name = 'Content'): array
    {
        return ['uri' => "/users/1/projects/{$id}", 'name' => $name];
    }

    /**
     * @param  list<array<string, mixed>>  $data
     * @return array{data: list<array<string, mixed>>, paging: array{next: null}}
     */
    private function items(array $data): array
    {
        return ['data' => $data, 'paging' => ['next' => null]];
    }

    /**
     * @return array{type: string, folder: array{uri: string, name: string}}
     */
    private function folder(string $uri, string $name): array
    {
        return ['type' => 'folder', 'folder' => ['uri' => $uri, 'name' => $name]];
    }

    /**
     * @return array{type: string, video: array{uri: string, name: string, duration: int, status: string, modified_time: string}}
     */
    private function video(int $id, string $name, int $duration = 1200): array
    {
        return [
            'type' => 'video',
            'video' => [
                'uri' => "/videos/{$id}",
                'name' => $name,
                'duration' => $duration,
                'status' => 'available',
                'modified_time' => '2026-11-05T12:00:00+00:00',
            ],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function playback(string $name, int $mp4Height = 1080): array
    {
        return [
            'hls' => ['link' => "https://player.vimeo.com/{$name}.m3u8"],
            'progressive' => [
                ['height' => 360, 'rendition' => '360p', 'fps' => 30, 'link' => "https://player.vimeo.com/{$name}-360.mp4"],
                ['height' => $mp4Height, 'rendition' => "{$mp4Height}p", 'fps' => 60, 'link' => "https://player.vimeo.com/{$name}-{$mp4Height}.mp4"],
            ],
        ];
    }
}
