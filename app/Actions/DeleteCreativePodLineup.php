<?php

declare(strict_types=1);

namespace App\Actions;

use App\Models\CreativePodLineup;
use App\Support\CreativePodLineupCsv;
use App\Support\CreativePodLineupPodCsv;
use App\Support\SeedFiles;
use RuntimeException;

/**
 * Removes a Creative pod lineup and its pods from the database and the committed CSVs together.
 */
class DeleteCreativePodLineup
{
    public function __construct(
        private CreativePodLineupCsv $lineupCsv,
        private CreativePodLineupPodCsv $lineupPodCsv,
    ) {}

    /**
     * @throws RuntimeException When a CSV cannot be written.
     */
    public function handle(CreativePodLineup $lineup): void
    {
        SeedFiles::transaction([$this->lineupCsv->path(), $this->lineupPodCsv->path()], function () use ($lineup): void {
            $lineup->delete();
            $this->lineupCsv->write();
            $this->lineupPodCsv->write();
        });
    }
}
