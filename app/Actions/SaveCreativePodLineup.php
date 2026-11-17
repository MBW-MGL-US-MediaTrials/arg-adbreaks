<?php

declare(strict_types=1);

namespace App\Actions;

use App\Models\CreativePod;
use App\Models\CreativePodLineup;
use App\Support\CreativePodLineupCsv;
use App\Support\CreativePodLineupPodCsv;
use App\Support\SeedFiles;
use RuntimeException;

/**
 * Saves a Creative pod lineup and its pods by break number to the database and the committed CSVs together.
 */
class SaveCreativePodLineup
{
    public function __construct(
        private CreativePodLineupCsv $lineupCsv,
        private CreativePodLineupPodCsv $lineupPodCsv,
    ) {}

    /**
     * @param  array<int, list<int>>  $podIdsByPosition  Pod IDs in play order, keyed by break number from 1. Break numbers left out play nothing.
     *
     * @throws RuntimeException When the database or the CSVs do not read back as saved.
     */
    public function handle(CreativePodLineup $lineup, string $description, array $podIdsByPosition): CreativePodLineup
    {
        $expected = array_map('array_values', array_filter($podIdsByPosition, fn (array $podIds): bool => $podIds !== []));
        ksort($expected);

        return SeedFiles::transaction([$this->lineupCsv->path(), $this->lineupPodCsv->path()], function () use ($lineup, $description, $expected): CreativePodLineup {
            $lineup->fill(['description' => $description])->save();
            $lineup->lineupPods()->delete();

            foreach ($expected as $position => $podIds) {
                foreach ($podIds as $order => $podId) {
                    $lineup->lineupPods()->create([
                        'break_position' => $position,
                        'sort_order' => $order + 1,
                        'creative_pod_id' => $podId,
                    ]);
                }
            }

            $this->lineupCsv->write();
            $this->lineupPodCsv->write();

            $savedLineup = CreativePodLineup::query()->with('lineupPods')->findOrFail($lineup->id);
            $saved = $savedLineup->lineupPods
                ->groupBy('break_position')
                ->map(fn ($rows): array => $rows->pluck('creative_pod_id')->all())
                ->all();

            if ($savedLineup->description !== $description || $saved !== $expected) {
                throw new RuntimeException("Creative pod lineup {$description} did not read back from the database as saved.");
            }

            $podKeys = CreativePod::query()->whereIn('id', array_merge([], ...array_values($expected)))->pluck('key', 'id');
            $expectedRows = [];

            foreach ($expected as $position => $podIds) {
                foreach ($podIds as $order => $podId) {
                    $expectedRows[] = [$position, $order + 1, $podKeys[$podId]];
                }
            }

            $rowsInFile = array_values(array_map(
                fn (array $row): array => [$row['break_position'], $row['sort_order'], $row['creative_pod_key']],
                array_filter($this->lineupPodCsv->read(), fn (array $row): bool => $row['creative_pod_lineup_key'] === $lineup->key),
            ));

            $lineupInFile = collect($this->lineupCsv->read())->firstWhere('key', $lineup->key);

            if ($rowsInFile !== $expectedRows || $lineupInFile === null || $lineupInFile['description'] !== $description) {
                throw new RuntimeException("Creative pod lineup {$description} did not read back from the committed CSVs as saved.");
            }

            return $savedLineup;
        });
    }
}
