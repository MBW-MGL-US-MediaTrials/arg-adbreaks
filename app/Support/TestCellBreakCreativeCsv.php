<?php

declare(strict_types=1);

namespace App\Support;

use App\Models\TestCellBreakCreative;
use Closure;
use RuntimeException;

/**
 * Each test cell's ordered Creatives for every break position, keyed by test cell key and Vimeo video ID.
 *
 * @extends SeedCsv<array{line: int, test_cell_key: string, break_position: int, sort_order: int, vimeo_video_id: int}>
 */
class TestCellBreakCreativeCsv extends SeedCsv
{
    public const string FileName = '050_test_cell_break_creatives.csv';

    public const array Columns = [
        'test_cell_key',
        'break_position',
        'sort_order',
        'vimeo_video_id',
    ];

    public function fileName(): string
    {
        return self::FileName;
    }

    public function columns(): array
    {
        return self::Columns;
    }

    /**
     * @throws RuntimeException
     */
    public function write(): void
    {
        $this->writeRows(
            TestCellBreakCreative::query()
                ->join('test_cells', 'test_cells.id', '=', 'test_cell_break_creatives.test_cell_id')
                ->join('media_assets', 'media_assets.id', '=', 'test_cell_break_creatives.creative_id')
                ->orderBy('test_cells.key')
                ->orderBy('test_cell_break_creatives.break_position')
                ->orderBy('test_cell_break_creatives.sort_order')
                ->select('test_cells.key as test_cell_key', 'test_cell_break_creatives.break_position', 'test_cell_break_creatives.sort_order', 'media_assets.vimeo_video_id')
                ->lazy()
                ->map(fn (TestCellBreakCreative $row): array => [$row->test_cell_key, $row->break_position, $row->sort_order, $row->vimeo_video_id]),
        );
    }

    /**
     * Rows for each test cell must be listed together, positions from 1 without gaps, and each position's Creatives in order from 1.
     *
     * @return list<array{line: int, test_cell_key: string, break_position: int, sort_order: int, vimeo_video_id: int}>
     *
     * @throws RuntimeException
     */
    public function read(): array
    {
        /** @var array<string, array{break_position: int, sort_order: int}> $previous */
        $previous = [];
        $currentCell = null;

        return $this->readRows(function (array $row, int $line, Closure $fail) use (&$previous, &$currentCell): array {
            if (! SetupKey::isValid($row['test_cell_key'])) {
                $fail('test_cell_key must be '.SetupKey::Rule.'.');
            }

            foreach (['break_position', 'sort_order', 'vimeo_video_id'] as $column) {
                if (! ctype_digit($row[$column]) || (int) $row[$column] < 1) {
                    $fail("{$column} must be a positive whole number.");
                }
            }

            $cell = strtolower($row['test_cell_key']);
            $position = (int) $row['break_position'];
            $sortOrder = (int) $row['sort_order'];

            if ($cell !== $currentCell && isset($previous[$cell])) {
                $fail("rows for test cell {$row['test_cell_key']} must be listed together.");
            }

            $last = $previous[$cell] ?? ['break_position' => 0, 'sort_order' => 0];
            $continuesPosition = $position === $last['break_position'] && $sortOrder === $last['sort_order'] + 1;
            $startsNextPosition = $position === $last['break_position'] + 1 && $sortOrder === 1;

            if (! $continuesPosition && ! $startsNextPosition) {
                $fail(isset($previous[$cell])
                    ? "test cell {$row['test_cell_key']} must continue break {$last['break_position']} at sort_order ".($last['sort_order'] + 1).' or start break '.($last['break_position'] + 1).' at sort_order 1.'
                    : "test cell {$row['test_cell_key']} must start at break_position 1, sort_order 1.");
            }

            $currentCell = $cell;
            $previous[$cell] = ['break_position' => $position, 'sort_order' => $sortOrder];

            return [
                'line' => $line,
                'test_cell_key' => $row['test_cell_key'],
                'break_position' => $position,
                'sort_order' => $sortOrder,
                'vimeo_video_id' => (int) $row['vimeo_video_id'],
            ];
        });
    }

    /**
     * @return Closure(string): never
     */
    public function failureAt(int $line): Closure
    {
        return $this->failure($line);
    }
}
