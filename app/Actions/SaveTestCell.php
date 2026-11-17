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
     * @param  array{key?: string, label: string, pause_creative_id: int, creative_pod_lineup_id: int}  $attributes  The key is only set when the test cell is created.
     *
     * @throws RuntimeException When the database or the CSV does not read back as saved.
     */
    public function handle(TestCell $cell, array $attributes): TestCell
    {
        return SeedFiles::transaction([$this->cellCsv->path()], function () use ($cell, $attributes): TestCell {
            $cell->fill($attributes)->save();
            $this->cellCsv->write();

            $saved = TestCell::query()->with(['pauseCreative', 'lineup'])->find($cell->id);
            $cellInFile = collect($this->cellCsv->read())->firstWhere('key', $cell->key);

            if ($saved === null
                || $saved->label !== $cell->label
                || (int) $saved->pause_creative_id !== (int) $cell->pause_creative_id
                || (int) $saved->creative_pod_lineup_id !== (int) $cell->creative_pod_lineup_id) {
                throw new RuntimeException("Test cell {$cell->key} did not read back from the database as saved.");
            }

            if ($cellInFile === null
                || $cellInFile['label'] !== $saved->label
                || $cellInFile['pause_creative_key'] !== $saved->pauseCreative->key
                || $cellInFile['creative_pod_lineup_key'] !== $saved->lineup?->key) {
                throw new RuntimeException("Test cell {$cell->key} did not read back from the committed CSV as saved.");
            }

            return $cell;
        });
    }
}
