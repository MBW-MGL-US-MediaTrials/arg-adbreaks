<?php

declare(strict_types=1);

namespace App\Actions;

use App\Models\TestCell;
use App\Support\TestCellCsv;
use App\Support\TestCellPodCreativeCsv;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Removes a test cell and its lineup from the database and the committed CSVs together.
 */
class DeleteTestCell
{
    public function __construct(
        private TestCellCsv $cellCsv,
        private TestCellPodCreativeCsv $lineupCsv,
    ) {}

    /**
     * @throws RuntimeException When a CSV cannot be written.
     */
    public function handle(TestCell $cell): void
    {
        DB::transaction(function () use ($cell): void {
            $cell->delete();
            $this->cellCsv->write();
            $this->lineupCsv->write();
        });
    }
}
