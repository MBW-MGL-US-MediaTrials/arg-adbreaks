<?php

declare(strict_types=1);

namespace App\Actions;

use App\Models\CreativePod;
use App\Support\CreativePodCreativeCsv;
use App\Support\CreativePodCsv;
use App\Support\SeedFiles;
use RuntimeException;

/**
 * Removes a Creative pod and its Creatives from the database and the committed CSVs together.
 */
class DeleteCreativePod
{
    public function __construct(
        private CreativePodCsv $podCsv,
        private CreativePodCreativeCsv $podCreativeCsv,
    ) {}

    /**
     * @throws RuntimeException When a CSV cannot be written.
     */
    public function handle(CreativePod $pod): void
    {
        SeedFiles::transaction([$this->podCsv->path(), $this->podCreativeCsv->path()], function () use ($pod): void {
            $pod->delete();
            $this->podCsv->write();
            $this->podCreativeCsv->write();
        });
    }
}
