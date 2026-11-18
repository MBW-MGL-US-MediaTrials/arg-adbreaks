<?php

declare(strict_types=1);

namespace Tests\Feature\Jobs;

use App\Jobs\SyncMediaCatalogJob;
use App\MediaSyncRunStatus;
use App\Models\MediaAsset;
use App\Models\MediaSyncRun;
use App\Support\MediaAssetCatalogCsv;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use RuntimeException;
use Tests\TestCase;

class SyncMediaCatalogJobTest extends TestCase
{
    use RefreshDatabase;

    public function test_successful_sync_records_counts_and_writes_the_seed_csv(): void
    {
        config([
            'services.vimeo.access_token' => 'test-token',
            'services.vimeo.content_folder_uri' => '/users/1/projects/100',
            'services.vimeo.creative_folder_uri' => '/users/1/projects/300',
        ]);
        Http::preventStrayRequests();
        Http::fake([
            'api.vimeo.com/users/1/projects/100?*' => Http::response(['uri' => '/users/1/projects/100', 'name' => 'Content']),
            'api.vimeo.com/users/1/projects/100/items*' => Http::response(['data' => [
                ['type' => 'video', 'video' => [
                    'uri' => '/videos/200',
                    'name' => 'Episode one',
                    'duration' => 1800,
                    'status' => 'available',
                    'modified_time' => '2026-11-05T12:00:00+00:00',
                ]],
            ], 'paging' => ['next' => null]]),
            'api.vimeo.com/videos?*' => Http::response(['data' => [[
                'uri' => '/videos/200',
                'play' => ['hls' => ['link' => 'https://player.vimeo.com/one.m3u8']],
            ]]]),
            'api.vimeo.com/users/1/projects/300?*' => Http::response(['uri' => '/users/1/projects/300', 'name' => 'Creative']),
            'api.vimeo.com/users/1/projects/300/items*' => Http::response(['data' => [], 'paging' => ['next' => null]]),
        ]);
        $run = MediaSyncRun::query()->create(['status' => MediaSyncRunStatus::Queued]);

        SyncMediaCatalogJob::dispatch($run);

        $run->refresh();
        $this->assertSame(MediaSyncRunStatus::Succeeded, $run->status);
        $this->assertSame([1, 1, 0, 0, 0], [$run->scanned_count, $run->created_count, $run->updated_count, $run->unchanged_count, $run->missing_count]);
        $this->assertNotNull($run->started_at);
        $this->assertNotNull($run->finished_at);
        $this->assertNotNull(MediaAsset::query()->sole()->synced_at);

        $rows = app(MediaAssetCatalogCsv::class)->read();
        $this->assertSame([200], array_column($rows, 'vimeo_video_id'));
        $this->assertStringNotContainsString('player.vimeo.com', (string) file_get_contents(app(MediaAssetCatalogCsv::class)->path()));
    }

    public function test_failed_sync_records_the_error_and_leaves_the_catalog_unchanged(): void
    {
        config([
            'services.vimeo.access_token' => null,
            'services.vimeo.content_folder_uri' => '/users/1/projects/100',
            'services.vimeo.creative_folder_uri' => '/users/1/projects/300',
        ]);
        $asset = MediaAsset::factory()->create(['title' => 'Untouched']);
        $run = MediaSyncRun::query()->create(['status' => MediaSyncRunStatus::Queued]);

        try {
            SyncMediaCatalogJob::dispatch($run);
            $this->fail('The sync queue rethrows the job failure.');
        } catch (RuntimeException $exception) {
            $this->assertSame('VIMEO_ACCESS_TOKEN is not set.', $exception->getMessage());
        }

        $run->refresh();
        $this->assertSame(MediaSyncRunStatus::Failed, $run->status);
        $this->assertSame('VIMEO_ACCESS_TOKEN is not set.', $run->error_message);
        $this->assertNotNull($run->finished_at);
        $this->assertSame('Untouched', $asset->refresh()->title);
        $this->assertFileDoesNotExist(app(MediaAssetCatalogCsv::class)->path());
    }
}
