<?php

declare(strict_types=1);

namespace Tests\Feature\Dev;

use App\Jobs\SyncMediaCatalogJob;
use App\MediaSyncRunStatus;
use App\Models\MediaSyncRun;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class CatalogSyncTest extends TestCase
{
    use RefreshDatabase;

    public function test_starting_a_sync_records_a_queued_run_and_dispatches_the_job(): void
    {
        Queue::fake();

        $this->from(route('dev.catalog.index'))
            ->post(route('dev.catalog.sync-runs.store'))
            ->assertRedirect(route('dev.catalog.index'))
            ->assertSessionHas('status', 'Sync started.');

        $run = MediaSyncRun::query()->sole();
        $this->assertSame(MediaSyncRunStatus::Queued, $run->status);
        Queue::assertPushed(SyncMediaCatalogJob::class, fn (SyncMediaCatalogJob $job): bool => $job->run->is($run) && $job->connection === 'deferred');
    }

    public function test_sync_runs_without_a_worker_even_with_database_queue_configured(): void
    {
        config(['queue.default' => 'database', 'services.vimeo.access_token' => null]);

        $this->post(route('dev.catalog.sync-runs.store'))->assertRedirect();

        $run = MediaSyncRun::query()->sole();
        $this->assertSame(MediaSyncRunStatus::Failed, $run->status);
        $this->assertStringContainsString('VIMEO_', $run->error_message);
        $this->assertDatabaseCount('jobs', 0);
    }

    public function test_a_second_sync_is_refused_while_one_is_in_progress(): void
    {
        Queue::fake();
        MediaSyncRun::query()->create(['status' => MediaSyncRunStatus::Running]);

        $this->post(route('dev.catalog.sync-runs.store'))
            ->assertSessionHas('status', 'A sync is already running. This page updates when it finishes.');

        $this->assertDatabaseCount('media_sync_runs', 1);
        Queue::assertNothingPushed();
    }

    public function test_an_abandoned_run_does_not_block_a_new_sync(): void
    {
        Queue::fake();
        $this->travelTo(now()->subMinutes(MediaSyncRun::StaleAfterMinutes + 1), function (): void {
            MediaSyncRun::query()->create(['status' => MediaSyncRunStatus::Running]);
        });

        $this->post(route('dev.catalog.sync-runs.store'))
            ->assertSessionHas('status', 'Sync started.');

        $this->assertDatabaseCount('media_sync_runs', 2);
        Queue::assertPushed(SyncMediaCatalogJob::class);
    }

    public function test_status_endpoint_reports_whether_the_run_is_still_in_progress(): void
    {
        $running = MediaSyncRun::query()->create(['status' => MediaSyncRunStatus::Running]);
        $finished = MediaSyncRun::query()->create(['status' => MediaSyncRunStatus::Succeeded]);

        $this->getJson(route('dev.catalog.sync-runs.show', $running))
            ->assertExactJson(['id' => $running->id, 'status' => 'running', 'in_progress' => true]);
        $this->getJson(route('dev.catalog.sync-runs.show', $finished))
            ->assertExactJson(['id' => $finished->id, 'status' => 'succeeded', 'in_progress' => false]);
    }

    public function test_catalog_page_polls_only_while_a_sync_is_in_progress(): void
    {
        $run = MediaSyncRun::query()->create(['status' => MediaSyncRunStatus::Queued]);

        $this->get(route('dev.catalog.index'))
            ->assertSee(route('dev.catalog.sync-runs.show', $run), false)
            ->assertSee('Syncing…');

        $run->update(['status' => MediaSyncRunStatus::Failed, 'error_message' => 'VIMEO_ACCESS_TOKEN is not set.', 'finished_at' => now()]);

        $this->get(route('dev.catalog.index'))
            ->assertDontSee('data-sync-run-url', false)
            ->assertSee('The last sync failed')
            ->assertSee('VIMEO_ACCESS_TOKEN is not set.');
    }
}
