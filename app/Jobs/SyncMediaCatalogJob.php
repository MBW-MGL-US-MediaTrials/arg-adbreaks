<?php

namespace App\Jobs;

use App\Actions\SyncVimeoCatalog;
use App\MediaSyncRunStatus;
use App\Models\MediaSyncRun;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Throwable;

class SyncMediaCatalogJob implements ShouldQueue
{
    use Queueable;

    /**
     * A full scan is not retried automatically: the engineer sees the failure and starts a new sync.
     */
    public int $tries = 1;

    /**
     * Must stay below the queue connection's retry_after (config/queue.php) and MediaSyncRun::StaleAfterMinutes.
     */
    public int $timeout = 240;

    public function __construct(public MediaSyncRun $run) {}

    public function handle(SyncVimeoCatalog $syncVimeoCatalog): void
    {
        $this->run->update([
            'status' => MediaSyncRunStatus::Running,
            'started_at' => now(),
        ]);

        $report = $syncVimeoCatalog();

        $this->run->update([
            'status' => MediaSyncRunStatus::Succeeded,
            'scanned_count' => $report['scanned'],
            'created_count' => $report['created'],
            'updated_count' => $report['updated'],
            'unchanged_count' => $report['unchanged'],
            'missing_count' => $report['missing'],
            'finished_at' => now(),
        ]);
    }

    public function failed(?Throwable $exception): void
    {
        $this->run->update([
            'status' => MediaSyncRunStatus::Failed,
            'error_message' => $exception?->getMessage() ?: 'The sync stopped without an error message. Check the application log.',
            'finished_at' => now(),
        ]);
    }
}
