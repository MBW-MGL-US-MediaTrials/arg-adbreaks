<?php

declare(strict_types=1);

namespace App\Actions;

use App\MediaAssetKind;
use App\Models\CreativePod;
use App\Models\MediaAsset;
use App\Models\MediaSource;
use App\Models\TestCell;
use App\Models\TestCellPodCreative;
use App\Support\CreativeSchedule;
use InvalidArgumentException;

/**
 * Combines a Content's pod times with a test cell's Creative lineup (decision 0001). The dev preview and participant playback share it.
 */
class ResolveCreativeSchedule
{
    public function handle(MediaAsset $content, TestCell $testCell): CreativeSchedule
    {
        if ($content->kind !== MediaAssetKind::Content) {
            throw new InvalidArgumentException("Media asset {$content->id} is not Content.");
        }

        $content->loadMissing(['sources', 'creativePods']);
        $testCell->loadMissing(['pauseCreative', 'podCreatives.creative.sources']);

        $problems = [];

        $contentSources = $this->sources($content);
        if ($contentSources === []) {
            $problems[] = "{$content->title} has no playback source. Sync the catalog.";
        }

        $lineups = $testCell->podCreatives->groupBy('pod_position');
        $podCount = $content->creativePods->count();
        $positionCount = $lineups->count();

        if ($podCount !== $positionCount) {
            $problems[] = "{$content->title} has ".$this->plural($podCount, 'pod')." but {$testCell->key} fills ".$this->plural($positionCount, 'position').'.';
        }

        $pods = [];
        $missingSourceTitles = [];

        foreach ($content->creativePods as $pod) {
            /** @var CreativePod $pod */
            $creatives = [];

            foreach ($lineups->get($pod->position, collect()) as $row) {
                /** @var TestCellPodCreative $row */
                $creative = $row->creative;
                $sources = $this->sources($creative);

                if ($sources === []) {
                    $missingSourceTitles[$creative->id] = $creative->title;
                }

                $creatives[] = [
                    'id' => $creative->id,
                    'title' => $creative->title,
                    'duration_seconds' => $creative->duration_seconds === null ? null : (float) $creative->duration_seconds,
                    'sources' => $sources,
                ];
            }

            $pods[] = [
                'position' => $pod->position,
                'at_seconds' => (float) $pod->at_seconds,
                'creatives' => $creatives,
            ];
        }

        foreach ($missingSourceTitles as $title) {
            $problems[] = "The Creative {$title} has no playback source. Sync the catalog.";
        }

        $pause = $testCell->pauseCreative;

        return new CreativeSchedule(
            contentSources: $contentSources,
            pods: $pods,
            pauseCreative: $pause === null ? null : [
                'key' => $pause->key,
                'label' => $pause->label,
                'image_url' => route('pause-creatives.image', $pause),
            ],
            problems: $problems,
        );
    }

    /**
     * @return list<array{src: string, type: string}>
     */
    private function sources(MediaAsset $asset): array
    {
        if ($asset->is_missing_from_vimeo) {
            return [];
        }

        return $asset->sources
            ->sortByDesc(fn (MediaSource $source): bool => $source->is_default)
            ->map(fn (MediaSource $source): array => ['src' => $source->url, 'type' => $source->mime_type])
            ->values()
            ->all();
    }

    private function plural(int $count, string $noun): string
    {
        return $count === 1 ? "1 {$noun}" : "{$count} {$noun}s";
    }
}
