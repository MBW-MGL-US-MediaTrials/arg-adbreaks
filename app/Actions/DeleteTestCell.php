<?php

declare(strict_types=1);

namespace App\Actions;

use App\Models\TestCell;
use App\Support\SeedFiles;
use App\Support\TestCellBreakCreativeCsv;
use App\Support\TestCellCsv;
use RuntimeException;

/**
 * Removes a test cell and its lineup from the database and the committed CSVs together.
 */
class DeleteTestCell
{
    public function __construct(
        private TestCellCsv $cellCsv,
        private TestCellBreakCreativeCsv $lineupCsv,
    ) {}

    /**
     * @throws RuntimeException When a CSV cannot be written.
     */
    public function handle(TestCell $cell): void
    {
        SeedFiles::transaction([$this->cellCsv->path(), $this->lineupCsv->path()], function () use ($cell): void {
            $cell->delete();
            $this->cellCsv->write();
            $this->lineupCsv->write();
        });
    }
}
