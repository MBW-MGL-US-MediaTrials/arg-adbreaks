<?php

namespace App\Console\Commands;

use App\Actions\RefreshVimeoPlayback;
use App\Models\MediaAsset;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Throwable;

#[Signature('media:refresh-playback {--scheduled : Run only when the 12-hour renewal is due or a retry is needed}')]
#[Description('Renew missing or expiring Vimeo playback links')]
class RefreshVimeoPlaybackCommand extends Command
{
    public function handle(RefreshVimeoPlayback $refresh): int
    {
        if (blank(config('services.vimeo.access_token'))) {
            $this->error($this->stamp('Playback renewal requires VIMEO_ACCESS_TOKEN.'));

            return self::FAILURE;
        }

        /** @var array<string, int> $outcomes */
        $outcomes = ['refreshed' => 0, 'skipped' => 0, 'failed' => 0];
        $report = function (string $outcome, MediaAsset $asset, string $detail) use (&$outcomes): void {
            $outcomes[$outcome]++;
            $title = $asset->title ?? $asset->vimeo_name ?? 'untitled';
            $line = $this->stamp(sprintf('%s %d "%s": %s', ucfirst($outcome), $asset->vimeo_video_id, $title, $detail));
            $outcome === 'failed' ? $this->error($line) : $this->line($line);
        };

        try {
            $count = $this->option('scheduled') ? $refresh->refreshIfDue($report) : $refresh(report: $report);
        } catch (Throwable $exception) {
            $this->error($this->stamp(sprintf(
                'Playback renewal failed after %d refreshed, %d skipped, %d failed: %s',
                $outcomes['refreshed'], $outcomes['skipped'], $outcomes['failed'], $exception->getMessage(),
            )));

            throw $exception;
        }

        if ($count === null) {
            $nextRun = $refresh->nextScheduledRenewal();
            $this->info($this->stamp($nextRun === null
                ? 'Playback renewal is not due.'
                : 'Playback renewal is not due until '.$nextRun->utc()->format('Y-m-d H:i:s T').'.'));

            return self::SUCCESS;
        }

        $this->info($this->stamp(sprintf(
            'Refreshed playback links for %d Vimeo videos (%d skipped).',
            $count, $outcomes['skipped'],
        )));

        return self::SUCCESS;
    }

    private function stamp(string $message): string
    {
        return '['.now()->utc()->format('Y-m-d H:i:s T').'] '.$message;
    }
}
