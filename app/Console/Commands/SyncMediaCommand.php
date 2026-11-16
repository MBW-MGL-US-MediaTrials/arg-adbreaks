<?php

namespace App\Console\Commands;

use App\Actions\SyncVimeoCatalog;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('media:sync')]
#[Description('Synchronize the Vimeo media catalog')]
class SyncMediaCommand extends Command
{
    public function handle(SyncVimeoCatalog $syncVimeoCatalog): int
    {
        $report = $syncVimeoCatalog();

        $this->info(sprintf(
            'Scanned %d Vimeo videos: %d created, %d updated, %d unchanged, %d missing.',
            $report['scanned'],
            $report['created'],
            $report['updated'],
            $report['unchanged'],
            $report['missing'],
        ));

        return self::SUCCESS;
    }
}
