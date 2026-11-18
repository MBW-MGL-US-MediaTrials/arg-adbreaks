<?php

namespace App\Console\Commands;

use App\Actions\RefreshVimeoPlayback;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('media:refresh-playback {--scheduled : Run only when the 12-hour renewal is due or a retry is needed}')]
#[Description('Renew missing or expiring Vimeo playback links')]
class RefreshVimeoPlaybackCommand extends Command
{
    public function handle(RefreshVimeoPlayback $refresh): int
    {
        if (blank(config('services.vimeo.access_token'))) {
            $this->error('Playback renewal requires VIMEO_ACCESS_TOKEN.');

            return self::FAILURE;
        }

        $count = $this->option('scheduled') ? $refresh->refreshIfDue() : $refresh();
        $this->info($count === null
            ? 'Playback renewal is not due.'
            : sprintf('Refreshed playback links for %d Vimeo videos.', $count));

        return self::SUCCESS;
    }
}
