<?php

declare(strict_types=1);

namespace App\Actions;

use App\Models\TestCell;
use App\Support\SeedFiles;
use App\Support\TestCellCsv;
use RuntimeException;

/**
 * Saves a test cell to the database and the committed CSV together (decision 0008).
 */
class SaveTestCell
{
    public function __construct(private TestCellCsv $cellCsv) {}

    /**
     * @param  array{test_cell_id: string, pause_creative_id: int, creative_pod_lineup_id: int}  $attributes
     *
     * @throws RuntimeException When the database or the CSV does not read back as saved.
     */
    public function handle(TestCell $cell, array $attributes): TestCell
    {
        return SeedFiles::transaction([$this->cellCsv->path()], function () use ($cell, $attributes): TestCell {
            $cell->fill($attributes)->save();
            $this->cellCsv->write();

            $saved = TestCell::query()->with(['pauseCreative', 'lineup'])->find($cell->id);
            $cellInFile = collect($this->cellCsv->read())->first(fn (array $row): bool => $row['test_cell_id'] === $cell->test_cell_id);

            if ($saved === null
                || $saved->test_cell_id !== $cell->test_cell_id
                || (int) $saved->pause_creative_id !== (int) $cell->pause_creative_id
                || (int) $saved->creative_pod_lineup_id !== (int) $cell->creative_pod_lineup_id) {
                throw new RuntimeException("Test cell {$cell->test_cell_id} did not read back from the database as saved.");
            }

            if ($cellInFile === null
                || $cellInFile['pause_creative_key'] !== $saved->pauseCreative->key
                || $cellInFile['creative_pod_lineup_key'] !== $saved->lineup?->key) {
                throw new RuntimeException("Test cell {$cell->test_cell_id} did not read back from the committed CSV as saved.");
            }

            return $cell;
        });
    }
}
