<?php

declare(strict_types=1);

namespace App\Support;

use App\MediaAssetKind;
use App\Models\MediaAsset;
use Illuminate\Support\Collection;

/**
 * Every active Content should have the same number of Creative breaks, so every participant sees the same Creative rotation
 * (DEC-20261117T214511Z-cork-doorway). A Content that differs still plays.
 */
final readonly class ContentBreakCounts
{
    /**
     * @param  Collection<int, int>  $countsByAssetId  Break counts for active Content, keyed by media asset ID.
     */
    public function __construct(private Collection $countsByAssetId) {}

    public static function forActiveContent(): self
    {
        return new self(
            MediaAsset::query()
                ->where('kind', MediaAssetKind::Content->value)
                ->where('is_active', true)
                ->withCount('creativeBreaks')
                ->pluck('creative_breaks_count', 'id')
                ->map(fn (mixed $count): int => (int) $count),
        );
    }

    /**
     * The study's break count: the count most active Content shares, or null when there is no Content or no single most common count.
     */
    public function expected(): ?int
    {
        $tally = $this->countsByAssetId->countBy()->sortDesc();

        if ($tally->isEmpty() || $tally->values()->get(1) === $tally->first()) {
            return null;
        }

        return (int) $tally->keys()->first();
    }

    public function isConsistent(): bool
    {
        return $this->countsByAssetId->unique()->count() <= 1;
    }

    /**
     * Whether an active Content's break count differs from the study's. Inactive Content is never flagged.
     */
    public function isMismatched(MediaAsset $content, int $breakCount): bool
    {
        if ($this->isConsistent() || ! $this->countsByAssetId->has($content->id)) {
            return false;
        }

        return $breakCount !== $this->expected();
    }

    /**
     * @return Collection<int, int> Number of active Content for each break count, keyed by break count, ascending.
     */
    public function tally(): Collection
    {
        return $this->countsByAssetId->countBy()->sortKeys();
    }
}
