<?php

namespace App\Http\Controllers\Dev;

use App\Http\Controllers\Controller;
use App\Jobs\SyncMediaCatalogJob;
use App\MediaSyncRunStatus;
use App\Models\MediaSyncRun;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Cache;

class CatalogSyncController extends Controller
{
    public function store(): RedirectResponse
    {
        $run = Cache::lock('media-catalog-sync-dispatch', 10)->block(5, function (): ?MediaSyncRun {
            if (MediaSyncRun::query()->inProgress()->exists()) {
                return null;
            }

            return MediaSyncRun::query()->create(['status' => MediaSyncRunStatus::Queued]);
        });

        if ($run === null) {
            return back()->with('status', 'A sync is already running. This page updates when it finishes.');
        }

        SyncMediaCatalogJob::dispatch($run)->onConnection('deferred');

        return back()->with('status', 'Sync started.');
    }

    public function show(MediaSyncRun $mediaSyncRun): JsonResponse
    {
        return response()->json([
            'id' => $mediaSyncRun->id,
            'status' => $mediaSyncRun->status->value,
            'in_progress' => $mediaSyncRun->isInProgress(),
        ]);
    }
}
