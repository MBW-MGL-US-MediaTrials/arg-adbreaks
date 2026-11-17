<?php

declare(strict_types=1);

namespace App\Actions;

use App\Models\CreativePod;
use App\Models\MediaAsset;
use App\Support\CreativeBreakPodCsv;
use App\Support\SeedFiles;
use RuntimeException;

/**
 * Saves the complete set of Creative pods for a Content's break positions to the database and the committed CSV together.
 */
class ReplaceBreakPods
{
    public function __construct(private CreativeBreakPodCsv $breakPodCsv) {}

    /**
     * @param  array<int, list<int>>  $podIdsByPosition  Pod IDs in play order, keyed by break position from 1. Positions left out play nothing.
     *
     * @throws RuntimeException When the database or the CSV does not read back as saved.
     */
    public function handle(MediaAsset $content, array $podIdsByPosition): void
    {
        $expected = array_filter($podIdsByPosition, fn (array $podIds): bool => $podIds !== []);
        ksort($expected);

        SeedFiles::transaction([$this->breakPodCsv->path()], function () use ($content, $expected): void {
            $content->breakPods()->delete();

            foreach ($expected as $position => $podIds) {
                foreach (array_values($podIds) as $order => $podId) {
                    $content->breakPods()->create([
                        'break_position' => $position,
                        'sort_order' => $order + 1,
                        'creative_pod_id' => $podId,
                    ]);
                }
            }

            $this->breakPodCsv->write();

            $saved = $content->breakPods()->get()
                ->groupBy('break_position')
                ->map(fn ($rows): array => $rows->pluck('creative_pod_id')->all())
                ->all();

            if ($saved !== $expected) {
                throw new RuntimeException("The Creative pods for {$content->title} did not read back from the database as saved.");
            }

            $podKeys = CreativePod::query()->whereIn('id', array_merge([], ...array_values($expected)))->pluck('key', 'id');
            $expectedRows = [];

            foreach ($expected as $position => $podIds) {
                foreach (array_values($podIds) as $order => $podId) {
                    $expectedRows[] = [$position, $order + 1, $podKeys[$podId]];
                }
            }

            $rowsInFile = array_values(array_map(
                fn (array $row): array => [$row['break_position'], $row['sort_order'], $row['creative_pod_key']],
                array_filter($this->breakPodCsv->read(), fn (array $row): bool => $row['vimeo_video_id'] === (int) $content->vimeo_video_id),
            ));

            if ($rowsInFile !== $expectedRows) {
                throw new RuntimeException("The Creative pods for {$content->title} did not read back from ".CreativeBreakPodCsv::FileName.' as saved.');
            }
        });
    }
}
