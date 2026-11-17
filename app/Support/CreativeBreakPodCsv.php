<?php

declare(strict_types=1);

namespace App\Support;

use App\Models\CreativeBreakPod;
use Closure;
use RuntimeException;

/**
 * The Creative pods assigned to each Content's break positions, in play order, keyed by Vimeo video ID and pod key.
 * A position with no rows plays nothing.
 *
 * @extends SeedCsv<array{line: int, vimeo_video_id: int, break_position: int, sort_order: int, creative_pod_key: string}>
 */
class CreativeBreakPodCsv extends SeedCsv
{
    public const string FileName = '080_creative_break_pods.csv';

    public const array Columns = [
        'vimeo_video_id',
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
            CreativeBreakPod::query()
                ->join('media_assets', 'media_assets.id', '=', 'creative_break_pods.media_asset_id')
                ->join('creative_pods', 'creative_pods.id', '=', 'creative_break_pods.creative_pod_id')
                ->orderBy('media_assets.vimeo_video_id')
                ->orderBy('creative_break_pods.break_position')
                ->orderBy('creative_break_pods.sort_order')
                ->select('media_assets.vimeo_video_id', 'creative_break_pods.break_position', 'creative_break_pods.sort_order', 'creative_pods.key as creative_pod_key')
                ->lazy()
                ->map(fn (CreativeBreakPod $row): array => [$row->vimeo_video_id, $row->break_position, $row->sort_order, $row->creative_pod_key]),
        );
    }

    /**
     * Rows for each video must be listed together with break positions increasing, and each position's pods in order from 1.
     * Positions may be skipped, because a break with no pods plays nothing.
     *
     * @return list<array{line: int, vimeo_video_id: int, break_position: int, sort_order: int, creative_pod_key: string}>
     *
     * @throws RuntimeException
     */
    public function read(): array
    {
        /** @var array<int, array{break_position: int, sort_order: int}> $previous */
        $previous = [];
        $currentVideo = null;

        return $this->readRows(function (array $row, int $line, Closure $fail) use (&$previous, &$currentVideo): array {
            foreach (['vimeo_video_id', 'break_position', 'sort_order'] as $column) {
                if (! ctype_digit($row[$column]) || (int) $row[$column] < 1) {
                    $fail("{$column} must be a positive whole number.");
                }
            }

            if (! CreativePodCsv::isKey($row['creative_pod_key'])) {
                $fail('creative_pod_key must be a lowercase ULID.');
            }

            $video = (int) $row['vimeo_video_id'];
            $position = (int) $row['break_position'];
            $sortOrder = (int) $row['sort_order'];

            if ($video !== $currentVideo && isset($previous[$video])) {
                $fail("rows for Vimeo video {$video} must be listed together.");
            }

            $last = $previous[$video] ?? ['break_position' => 0, 'sort_order' => 0];
            $continuesPosition = $position === $last['break_position'] && $sortOrder === $last['sort_order'] + 1;
            $startsLaterPosition = $position > $last['break_position'] && $sortOrder === 1;

            if (! $continuesPosition && ! $startsLaterPosition) {
                $fail(isset($previous[$video])
                    ? "Vimeo video {$video} must continue break {$last['break_position']} at sort_order ".($last['sort_order'] + 1).' or start a later break at sort_order 1.'
                    : "Vimeo video {$video} must start each break at sort_order 1.");
            }

            $currentVideo = $video;
            $previous[$video] = ['break_position' => $position, 'sort_order' => $sortOrder];

            return [
                'line' => $line,
                'vimeo_video_id' => $video,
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
