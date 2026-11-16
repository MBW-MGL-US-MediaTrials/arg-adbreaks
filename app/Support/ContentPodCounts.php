<?php

declare(strict_types=1);

namespace App\Support;

use App\MediaAssetKind;
use App\Models\MediaAsset;
use Illuminate\Support\Collection;

/**
 * Every active Content must have the same number of Creative pods for test cells to apply (decision 0001).
 */
final readonly class ContentPodCounts
{
    /**
     * @param  Collection<int, int>  $countsByAssetId  Pod counts for active Content, keyed by media asset ID.
     */
    public function __construct(private Collection $countsByAssetId) {}

    public static function forActiveContent(): self
    {
        return new self(
            MediaAsset::query()
                ->where('kind', MediaAssetKind::Content->value)
                ->where('is_active', true)
                ->withCount('creativePods')
                ->pluck('creative_pods_count', 'id')
                ->map(fn (mixed $count): int => (int) $count),
        );
    }

    /**
     * The study's pod count: the count most active Content shares, or null when there is no Content or no single most common count.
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
     * Whether an active Content's pod count differs from the study's. Inactive Content is never flagged.
     */
    public function isMismatched(MediaAsset $content, int $podCount): bool
    {
        if ($this->isConsistent() || ! $this->countsByAssetId->has($content->id)) {
            return false;
        }

        return $podCount !== $this->expected();
    }

    /**
     * @return Collection<int, int> Number of active Content for each pod count, keyed by pod count, ascending.
     */
    public function tally(): Collection
    {
        return $this->countsByAssetId->countBy()->sortKeys();
    }
}
