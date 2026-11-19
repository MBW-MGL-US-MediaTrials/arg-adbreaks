<?php

declare(strict_types=1);

namespace App\Support;

use App\Models\TestCell;
use Closure;
use RuntimeException;

/**
 * The committed test cells, keyed by the value the survey sends. Listed after lineups, because assigned cells name one.
 *
 * @extends SeedCsv<array{line: int, test_cell_id: string, pause_creative_key: string, creative_pod_lineup_key: string}>
 */
class TestCellCsv extends SeedCsv
{
    public const string FileName = '100_test_cells.csv';

    public const array Columns = [
        'test_cell_id',
        'pause_creative_key',
        'creative_pod_lineup_key',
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
            TestCell::query()
                ->join('pause_creatives', 'pause_creatives.id', '=', 'test_cells.pause_creative_id')
                ->leftJoin('creative_pod_lineups', 'creative_pod_lineups.id', '=', 'test_cells.creative_pod_lineup_id')
                ->orderBy('test_cells.test_cell_id')
                ->select('test_cells.test_cell_id', 'pause_creatives.key as pause_creative_key', 'creative_pod_lineups.key as creative_pod_lineup_key')
                ->lazy()
                ->map(fn (TestCell $cell): array => [$cell->test_cell_id, $cell->pause_creative_key, $cell->creative_pod_lineup_key ?? '']),
        );
    }

    /**
     * @return list<array{line: int, test_cell_id: string, pause_creative_key: string, creative_pod_lineup_key: string}>
     *
     * @throws RuntimeException
     */
    public function read(): array
    {
        $seen = [];

        return $this->readRows(function (array $row, int $line, Closure $fail) use (&$seen): array {
            if (preg_match(TestCell::SurveyIdPattern, $row['test_cell_id']) !== 1) {
                $fail('test_cell_id must be '.TestCell::SurveyIdRule.'.');
            }

            if (isset($seen[strtolower($row['test_cell_id'])])) {
                $fail("test_cell_id {$row['test_cell_id']} is listed more than once.");
            }

            if (! SetupKey::isValid($row['pause_creative_key'])) {
                $fail('pause_creative_key must be '.SetupKey::Rule.'.');
            }

            if ($row['creative_pod_lineup_key'] !== '' && ! CreativePodCsv::isKey($row['creative_pod_lineup_key'])) {
                $fail('creative_pod_lineup_key must be blank or a lowercase ULID.');
            }

            $seen[strtolower($row['test_cell_id'])] = true;

            return ['line' => $line, ...$row];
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
