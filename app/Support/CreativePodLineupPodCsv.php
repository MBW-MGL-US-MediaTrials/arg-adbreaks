<?php

declare(strict_types=1);

namespace App\Support;

use App\Models\CreativePodLineupPod;
use Closure;
use RuntimeException;

/**
 * Each Creative pod lineup's pods by break number, in play order, keyed by lineup key and pod key.
 * A break number with no rows plays nothing.
 *
 * @extends SeedCsv<array{line: int, creative_pod_lineup_key: string, break_position: int, sort_order: int, creative_pod_key: string}>
 */
class CreativePodLineupPodCsv extends SeedCsv
{
    public const string FileName = '090_creative_pod_lineup_pods.csv';

    public const array Columns = [
        'creative_pod_lineup_key',
        'break_position',
        'sort_order',
        'creative_pod_key',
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
            CreativePodLineupPod::query()
                ->join('creative_pod_lineups', 'creative_pod_lineups.id', '=', 'creative_pod_lineup_pods.creative_pod_lineup_id')
                ->join('creative_pods', 'creative_pods.id', '=', 'creative_pod_lineup_pods.creative_pod_id')
                ->orderBy('creative_pod_lineups.key')
                ->orderBy('creative_pod_lineup_pods.break_position')
                ->orderBy('creative_pod_lineup_pods.sort_order')
                ->select('creative_pod_lineups.key as creative_pod_lineup_key', 'creative_pod_lineup_pods.break_position', 'creative_pod_lineup_pods.sort_order', 'creative_pods.key as creative_pod_key')
                ->lazy()
                ->map(fn (CreativePodLineupPod $row): array => [$row->creative_pod_lineup_key, $row->break_position, $row->sort_order, $row->creative_pod_key]),
        );
    }

    /**
     * Rows for each lineup must be listed together with break numbers increasing, and each break's pods in order from 1.
     * Break numbers may be skipped, because a break with no pods plays nothing.
     *
     * @return list<array{line: int, creative_pod_lineup_key: string, break_position: int, sort_order: int, creative_pod_key: string}>
     *
     * @throws RuntimeException
     */
    public function read(): array
    {
        /** @var array<string, array{break_position: int, sort_order: int}> $previous */
        $previous = [];
        $currentLineup = null;

        return $this->readRows(function (array $row, int $line, Closure $fail) use (&$previous, &$currentLineup): array {
            foreach (['creative_pod_lineup_key', 'creative_pod_key'] as $column) {
                if (! CreativePodCsv::isKey($row[$column])) {
                    $fail("{$column} must be a lowercase ULID.");
                }
            }

            foreach (['break_position', 'sort_order'] as $column) {
                if (! ctype_digit($row[$column]) || (int) $row[$column] < 1) {
                    $fail("{$column} must be a positive whole number.");
                }
            }

            $lineup = $row['creative_pod_lineup_key'];
            $position = (int) $row['break_position'];
            $sortOrder = (int) $row['sort_order'];

            if ($lineup !== $currentLineup && isset($previous[$lineup])) {
                $fail("rows for lineup {$lineup} must be listed together.");
            }

            $last = $previous[$lineup] ?? ['break_position' => 0, 'sort_order' => 0];
            $continuesPosition = $position === $last['break_position'] && $sortOrder === $last['sort_order'] + 1;
            $startsLaterPosition = $position > $last['break_position'] && $sortOrder === 1;

            if (! $continuesPosition && ! $startsLaterPosition) {
                $fail(isset($previous[$lineup])
                    ? "lineup {$lineup} must continue break {$last['break_position']} at sort_order ".($last['sort_order'] + 1).' or start a later break at sort_order 1.'
                    : "lineup {$lineup} must start each break at sort_order 1.");
            }

            $currentLineup = $lineup;
            $previous[$lineup] = ['break_position' => $position, 'sort_order' => $sortOrder];

            return [
                'line' => $line,
                'creative_pod_lineup_key' => $lineup,
                'break_position' => $position,
                'sort_order' => $sortOrder,
                'creative_pod_key' => $row['creative_pod_key'],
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
