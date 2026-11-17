<?php

declare(strict_types=1);

namespace App\Actions;

use App\Models\MediaAsset;
use App\Models\TestCell;
use App\Support\SeedFiles;
use App\Support\TestCellBreakCreativeCsv;
use App\Support\TestCellCsv;
use RuntimeException;

/**
 * Saves a test cell and its complete Creative lineup to the database and the committed CSVs together (decision 0008).
 */
class SaveTestCell
{
    public function __construct(
        private TestCellCsv $cellCsv,
        private TestCellBreakCreativeCsv $lineupCsv,
    ) {}

    /**
     * @param  array{key?: string, label: string, pause_creative_id: int}  $attributes  The key is only set when the test cell is created.
     * @param  list<list<int>>  $lineup  Creative IDs in play order for each break position, starting with position 1.
     *
     * @throws RuntimeException When the database or the CSVs do not read back as saved.
     */
    public function handle(TestCell $cell, array $attributes, array $lineup): TestCell
    {
        return SeedFiles::transaction([$this->cellCsv->path(), $this->lineupCsv->path()], function () use ($cell, $attributes, $lineup): TestCell {
            $cell->fill($attributes)->save();
            $cell->breakCreatives()->delete();

            foreach ($lineup as $index => $creativeIds) {
                foreach (array_values($creativeIds) as $order => $creativeId) {
                    $cell->breakCreatives()->create([
                        'break_position' => $index + 1,
                        'sort_order' => $order + 1,
                        'creative_id' => $creativeId,
                    ]);
                }
            }

            $this->cellCsv->write();
            $this->lineupCsv->write();

            $saved = $cell->breakCreatives()->get()
                ->groupBy('break_position')
                ->map(fn ($rows): array => $rows->pluck('creative_id')->all())
                ->values()
                ->all();

            if ($saved !== $lineup) {
                throw new RuntimeException("The lineup for test cell {$cell->key} did not read back from the database as saved.");
            }

            $videoIds = MediaAsset::query()->whereIn('id', array_merge(...$lineup))->pluck('vimeo_video_id', 'id');
            $expectedRows = [];

            foreach ($lineup as $index => $creativeIds) {
                foreach ($creativeIds as $order => $creativeId) {
                    $expectedRows[] = [$index + 1, $order + 1, (int) $videoIds[$creativeId]];
                }
            }

            $rowsInFile = array_values(array_map(
                fn (array $row): array => [$row['break_position'], $row['sort_order'], $row['vimeo_video_id']],
                array_filter($this->lineupCsv->read(), fn (array $row): bool => $row['test_cell_key'] === $cell->key),
            ));

            $cellInFile = collect($this->cellCsv->read())->firstWhere('key', $cell->key);

            if ($rowsInFile !== $expectedRows || $cellInFile === null || $cellInFile['label'] !== $cell->label) {
                throw new RuntimeException("Test cell {$cell->key} did not read back from the committed CSVs as saved.");
            }

            return $cell;
        });
    }
}
