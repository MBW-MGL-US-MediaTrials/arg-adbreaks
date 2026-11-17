<?php

declare(strict_types=1);

namespace App\Support;

use App\Models\CreativeBreak;
use Closure;
use RuntimeException;

/**
 * The committed Creative break positions for each Content, keyed by stable Vimeo video ID (decisions 0005 and 0006).
 *
 * @extends SeedCsv<array{line: int, vimeo_video_id: int, position: int, at_seconds: string}>
 */
class CreativeBreakCsv extends SeedCsv
{
    public const string FileName = '020_creative_breaks.csv';

    public const array Columns = [
        'vimeo_video_id',
        'position',
        'at_seconds',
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
            CreativeBreak::query()
                ->join('media_assets', 'media_assets.id', '=', 'creative_breaks.media_asset_id')
                ->orderBy('media_assets.vimeo_video_id')
                ->orderBy('creative_breaks.position')
                ->select('media_assets.vimeo_video_id', 'creative_breaks.position', 'creative_breaks.at_seconds')
                ->lazy()
                ->map(fn (CreativeBreak $creativeBreak): array => [$creativeBreak->vimeo_video_id, $creativeBreak->position, $creativeBreak->at_seconds]),
        );
    }

    /**
     * Rows for each video must be listed together with positions 1..n in order and strictly increasing times.
     *
     * @return list<array{line: int, vimeo_video_id: int, position: int, at_seconds: string}>
     *
     * @throws RuntimeException
     */
    public function read(): array
    {
        /** @var array<int, array{position: int, at_milliseconds: int}> $previous */
        $previous = [];
        $currentVideoId = null;

        return $this->readRows(function (array $row, int $line, Closure $fail) use (&$previous, &$currentVideoId): array {
            if (! ctype_digit($row['vimeo_video_id']) || (int) $row['vimeo_video_id'] < 1) {
                $fail('vimeo_video_id must be a positive whole number.');
            }

            if (! ctype_digit($row['position']) || (int) $row['position'] < 1) {
                $fail('position must be a positive whole number.');
            }

            if (preg_match('/^\d+(\.\d{1,3})?$/', $row['at_seconds']) !== 1) {
                $fail('at_seconds must be a non-negative number with at most 3 decimal places.');
            }

            $videoId = (int) $row['vimeo_video_id'];
            $position = (int) $row['position'];
            $atMilliseconds = (int) round((float) $row['at_seconds'] * 1000);

            if ($videoId !== $currentVideoId && isset($previous[$videoId])) {
                $fail("rows for Vimeo video {$videoId} must be listed together.");
            }

            $expectedPosition = ($previous[$videoId]['position'] ?? 0) + 1;

            if ($position !== $expectedPosition) {
                $fail("Vimeo video {$videoId} position must be {$expectedPosition}, found {$position}.");
            }

            if (isset($previous[$videoId]) && $atMilliseconds <= $previous[$videoId]['at_milliseconds']) {
                $fail("Vimeo video {$videoId} break {$position} must be later than break ".($position - 1).'.');
            }

            $currentVideoId = $videoId;
            $previous[$videoId] = ['position' => $position, 'at_milliseconds' => $atMilliseconds];

            return ['line' => $line, 'vimeo_video_id' => $videoId, 'position' => $position, 'at_seconds' => number_format($atMilliseconds / 1000, 3, '.', '')];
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
