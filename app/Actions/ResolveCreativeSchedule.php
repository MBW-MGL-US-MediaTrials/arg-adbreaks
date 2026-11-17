<?php

declare(strict_types=1);

namespace App\Actions;

use App\MediaAssetKind;
use App\Models\CreativeBreak;
use App\Models\MediaAsset;
use App\Models\MediaSource;
use App\Models\TestCell;
use App\Models\TestCellBreakCreative;
use App\Support\CreativeSchedule;
use InvalidArgumentException;

/**
 * Combines a Content's break times with a test cell's Creative lineup (decision 0001). The dev preview and participant playback share it.
 */
class ResolveCreativeSchedule
{
    public function handle(MediaAsset $content, TestCell $testCell): CreativeSchedule
    {
        if ($content->kind !== MediaAssetKind::Content) {
            throw new InvalidArgumentException("Media asset {$content->id} is not Content.");
        }

        $content->loadMissing(['sources', 'creativeBreaks']);
        $testCell->loadMissing(['pauseCreative', 'breakCreatives.creative.sources']);

        $problems = [];

        $contentSources = $this->sources($content);
        if ($contentSources === []) {
            $problems[] = "{$content->title} has no playback source. Sync the catalog.";
        }

        $lineups = $testCell->breakCreatives->groupBy('break_position');
        $breakCount = $content->creativeBreaks->count();
        $positionCount = $lineups->count();

        if ($breakCount !== $positionCount) {
            $problems[] = "{$content->title} has ".$this->plural($breakCount, 'break')." but {$testCell->key} fills ".$this->plural($positionCount, 'position').'.';
        }

        $creativeBreaks = [];
        $missingSourceTitles = [];
        $notCreativeTitles = [];

        foreach ($content->creativeBreaks as $creativeBreak) {
            /** @var CreativeBreak $creativeBreak */
            $creatives = [];

            foreach ($lineups->get($creativeBreak->position, collect()) as $row) {
                /** @var TestCellBreakCreative $row */
                $creative = $row->creative;

                // A catalog sync can move an assigned asset into the Content folder after the cell was saved.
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
            $problems[] = "{$title} is assigned to {$testCell->key} but is no longer a Creative. Edit the test cell.";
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
