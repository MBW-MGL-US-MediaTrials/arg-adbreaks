<?php

declare(strict_types=1);

namespace App\Support;

use App\Models\CreativePodCreative;
use Closure;
use RuntimeException;

/**
 * Each Creative pod's Creatives in play order, keyed by pod key and Vimeo video ID.
 *
 * @extends SeedCsv<array{line: int, creative_pod_key: string, sort_order: int, vimeo_video_id: int}>
 */
class CreativePodCreativeCsv extends SeedCsv
{
    public const string FileName = '070_creative_pod_creatives.csv';

    public const array Columns = [
        'creative_pod_key',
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
            CreativePodCreative::query()
                ->join('creative_pods', 'creative_pods.id', '=', 'creative_pod_creatives.creative_pod_id')
                ->join('media_assets', 'media_assets.id', '=', 'creative_pod_creatives.creative_id')
                ->orderBy('creative_pods.key')
                ->orderBy('creative_pod_creatives.sort_order')
                ->select('creative_pods.key as creative_pod_key', 'creative_pod_creatives.sort_order', 'media_assets.vimeo_video_id')
                ->lazy()
                ->map(fn (CreativePodCreative $row): array => [$row->creative_pod_key, $row->sort_order, $row->vimeo_video_id]),
        );
    }

    /**
     * Rows for each pod must be listed together, in play order from 1 without gaps.
     *
     * @return list<array{line: int, creative_pod_key: string, sort_order: int, vimeo_video_id: int}>
     *
     * @throws RuntimeException
     */
    public function read(): array
    {
        /** @var array<string, int> $lastSortOrder */
        $lastSortOrder = [];
        $currentPod = null;

        return $this->readRows(function (array $row, int $line, Closure $fail) use (&$lastSortOrder, &$currentPod): array {
            $pod = $row['creative_pod_key'];

            if (! CreativePodCsv::isKey($pod)) {
                $fail('creative_pod_key must be a lowercase ULID.');
            }

            foreach (['sort_order', 'vimeo_video_id'] as $column) {
                if (! ctype_digit($row[$column]) || (int) $row[$column] < 1) {
                    $fail("{$column} must be a positive whole number.");
                }
            }

            if ($pod !== $currentPod && isset($lastSortOrder[$pod])) {
                $fail("rows for Creative pod {$pod} must be listed together.");
            }

            $expected = ($lastSortOrder[$pod] ?? 0) + 1;

            if ((int) $row['sort_order'] !== $expected) {
                $fail("Creative pod {$pod} must continue at sort_order {$expected}.");
            }

            $currentPod = $pod;
            $lastSortOrder[$pod] = $expected;

            return [
                'line' => $line,
                'creative_pod_key' => $pod,
                'sort_order' => $expected,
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
