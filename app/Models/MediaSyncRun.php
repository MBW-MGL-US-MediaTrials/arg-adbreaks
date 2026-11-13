<?php

namespace App\Models;

use App\MediaSyncRunStatus;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

#[Fillable([
    'status',
    'scanned_count',
    'created_count',
    'updated_count',
    'unchanged_count',
    'missing_count',
    'error_message',
    'started_at',
    'finished_at',
])]
class MediaSyncRun extends Model
{
    /**
     * A queued or running sync older than this is treated as abandoned (for example, a worker that was killed),
     * so it no longer blocks a new sync. Must exceed the job timeout.
     */
    public const int StaleAfterMinutes = 10;

    /**
     * @param  Builder<self>  $query
     */
    #[Scope]
    protected function inProgress(Builder $query): void
    {
        $query
            ->whereIn('status', [MediaSyncRunStatus::Queued, MediaSyncRunStatus::Running])
            ->where('created_at', '>=', now()->subMinutes(self::StaleAfterMinutes));
    }

    public function isInProgress(): bool
    {
        return $this->status->isActive() && $this->created_at->gte(now()->subMinutes(self::StaleAfterMinutes));
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'status' => MediaSyncRunStatus::class,
            'started_at' => 'datetime',
            'finished_at' => 'datetime',
        ];
    }
}
