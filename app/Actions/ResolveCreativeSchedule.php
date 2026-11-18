<?php

declare(strict_types=1);

namespace App\Actions;

use App\MediaAssetKind;
use App\Models\CreativeBreak;
use App\Models\CreativePodCreative;
use App\Models\CreativePodLineupPod;
use App\Models\MediaAsset;
use App\Models\MediaSource;
use App\Models\TestCell;
use App\Support\ContentBreakCounts;
use App\Support\CreativeSchedule;
use InvalidArgumentException;

/**
 * Combines a Content's break times with a test cell's Creative pod lineup and pause Creative (DEC-20261117T224401Z-pine-frame).
 * Lineup break 1 plays at the Content's first break, and so on. The dev preview and participant playback share it.
 */
class ResolveCreativeSchedule
{
    public function handle(MediaAsset $content, TestCell $testCell): CreativeSchedule
    {
        if ($content->kind !== MediaAssetKind::Content) {
            throw new InvalidArgumentException("Media asset {$content->id} is not Content.");
        }

        $content->loadMissing(['sources', 'creativeBreaks']);
        $testCell->loadMissing(['pauseCreative', 'lineup.lineupPods.creativePod.podCreatives.creative.sources']);

        $problems = [];
        $warnings = [];

        $contentSources = $this->sources($content);
        if ($contentSources === []) {
            $problems[] = "{$content->title} has no playback source. Sync the catalog.";
        }

        $lineup = $testCell->lineup;

        if ($lineup === null) {
            $problems[] = "Test cell {$testCell->test_cell_id} has no Creative pod lineup. Choose one on Test cells.";
        }

        $podsByPosition = $lineup?->lineupPods->groupBy('break_position') ?? collect();
        $breakCount = $content->creativeBreaks->count();
        $breakCounts = ContentBreakCounts::forActiveContent();

        if ($breakCounts->isMismatched($content, $breakCount)) {
            $warnings[] = "{$content->title} has ".$this->plural($breakCount, 'break').', but most study Content has '.$breakCounts->expected().'.';
        }

        foreach ($podsByPosition->keys()->filter(fn (int $position): bool => $position > $breakCount) as $position) {
            $warnings[] = "{$lineup->description} has pods for break {$position}, but {$content->title} has only ".$this->plural($breakCount, 'break').', so they do not play.';
        }

        $creativeBreaks = [];
        $missingSourceTitles = [];
        $notCreativeTitles = [];

        foreach ($content->creativeBreaks as $creativeBreak) {
            /** @var CreativeBreak $creativeBreak */
            $creatives = [];
            $breakPods = $podsByPosition->get($creativeBreak->position, collect());

            if ($lineup !== null && $breakPods->isEmpty()) {
                $warnings[] = "Break {$creativeBreak->position} has no pods in {$lineup->description}, so it plays nothing.";
            }

            $podCreatives = $breakPods->flatMap(fn (CreativePodLineupPod $lineupPod) => $lineupPod->creativePod->podCreatives);

            foreach ($podCreatives as $podCreative) {
                /** @var CreativePodCreative $podCreative */
                $creative = $podCreative->creative;

                // A catalog sync can move an assigned asset into the Content folder after the pod was saved.
                if ($creative->kind !== MediaAssetKind::Creative) {
                    $notCreativeTitles[$creative->id] = $creative->title;
                }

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

            $creativeBreaks[] = [
                'position' => $creativeBreak->position,
                'at_seconds' => (float) $creativeBreak->at_seconds,
                'creatives' => $creatives,
            ];
        }

        foreach ($notCreativeTitles as $title) {
            $problems[] = "{$title} is in a Creative pod but is no longer a Creative. Edit the pod.";
        }

        foreach ($missingSourceTitles as $title) {
            $problems[] = "The Creative {$title} has no playback source. Sync the catalog.";
        }

        $pause = $testCell->pauseCreative;
        $thumbnailUrl = $content->thumbnailUrl();

        if ($pause !== null && $thumbnailUrl === null) {
            $problems[] = "{$content->title} has no thumbnail for the pause Creative. Upload one in the Content catalog.";
        }

        return new CreativeSchedule(
            contentSources: $contentSources,
            breaks: $creativeBreaks,
            pauseCreative: $pause === null ? null : [
                'key' => $pause->key,
                'label' => $pause->label,
                'image_url' => $pause->imageUrl(),
                'fill_color' => $pause->fill_color,
            ],
            content: [
                'title' => $content->title,
                'thumbnail_url' => $thumbnailUrl,
                'duration_seconds' => $content->duration_seconds === null ? null : (float) $content->duration_seconds,
            ],
            problems: $problems,
            warnings: $warnings,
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
