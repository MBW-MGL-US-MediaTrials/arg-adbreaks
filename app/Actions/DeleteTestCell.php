<?php

declare(strict_types=1);

namespace App\Actions;

use App\Models\TestCell;
use App\Support\SeedFiles;
use App\Support\TestCellCsv;
use RuntimeException;

/**
 * Removes a test cell from the database and the committed CSV together.
 */
class DeleteTestCell
{
    public function __construct(private TestCellCsv $cellCsv) {}

    /**
     * @throws RuntimeException When a CSV cannot be written.
     */
    public function handle(TestCell $cell): void
    {
        SeedFiles::transaction([$this->cellCsv->path()], function () use ($cell): void {
            $cell->delete();
            $this->cellCsv->write();
        });
    }
}
