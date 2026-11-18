<?php

declare(strict_types=1);

namespace App\Actions;

use App\MediaAssetKind;
use App\Models\MediaAsset;
use App\Models\MediaSource;
use App\Support\MediaAssetCatalogCsv;
use App\Support\SeedFiles;
use App\Support\VimeoCatalogScanner;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\File;

class SyncVimeoCatalog
{
    public function __construct(
        private VimeoCatalogScanner $scanner,
        private MediaAssetCatalogCsv $catalogCsv,
    ) {}

    /**
     * @return array{scanned: int, created: int, updated: int, unchanged: int, missing: int}
     */
    public function __invoke(): array
    {
        $videos = $this->scanner->scan();
        $discoveredVimeoIds = array_fill_keys(array_column($videos, 'vimeo_video_id'), true);

        $syncedAt = now();

        // Assets are read under the seed-file lock, so a thumbnail saved during the Vimeo scan is not overwritten with a stale row.
        return SeedFiles::exclusively(function () use ($videos, $discoveredVimeoIds, $syncedAt): array {
            $orphanedThumbnails = [];

            $counts = SeedFiles::transaction([$this->catalogCsv->path()], function () use ($videos, $discoveredVimeoIds, $syncedAt, &$orphanedThumbnails): array {
                return $this->sync($videos, $discoveredVimeoIds, $syncedAt, $orphanedThumbnails);
            });

            foreach ($orphanedThumbnails as $thumbnailFile) {
                File::delete($this->catalogCsv->thumbnailPath($thumbnailFile));
            }

            return $counts;
        });
    }

    /**
     * @param  list<array<string, mixed>>  $videos
     * @param  array<int, true>  $discoveredVimeoIds
     * @param  list<string>  $orphanedThumbnails  Receives the thumbnails of Content that moved to the Creative folder.
     * @return array{scanned: int, created: int, updated: int, unchanged: int, missing: int}
     */
    private function sync(array $videos, array $discoveredVimeoIds, CarbonInterface $syncedAt, array &$orphanedThumbnails): array
    {
        $assetsByVimeoId = MediaAsset::query()
            ->with('sources')
            ->get()
            ->keyBy('vimeo_video_id');

        $counts = [
            'scanned' => count($videos),
            'created' => 0,
            'updated' => 0,
            'unchanged' => 0,
            'missing' => 0,
        ];

        foreach ($assetsByVimeoId as $vimeoVideoId => $asset) {
            if (isset($discoveredVimeoIds[$vimeoVideoId])) {
                continue;
            }

            if (! $asset->is_missing_from_vimeo) {
                $asset->update(['is_missing_from_vimeo' => true]);
            }

            $counts['missing']++;
        }

        foreach ($videos as $video) {
            $asset = $assetsByVimeoId->get($video['vimeo_video_id']);
            $isNew = $asset === null;
            $asset ??= new MediaAsset([
                'vimeo_video_id' => $video['vimeo_video_id'],
                'title' => $video['name'],
            ]);

            $asset->fill([
                'kind' => $video['kind'],
                'vimeo_name' => $video['name'],
                'vimeo_folder_path' => implode(' / ', $video['folders']),
                'duration_seconds' => $video['duration_seconds'],
                'frame_rate' => $video['frame_rate'],
                'vimeo_status' => $video['status'],
                'vimeo_modified_at' => $video['modified_time'],
                'is_missing_from_vimeo' => false,
            ]);

            // Only Content has a thumbnail (decision 0010) or an approved content_id.
            if ($asset->kind !== MediaAssetKind::Content && $asset->thumbnail_file !== null) {
                $orphanedThumbnails[] = $asset->thumbnail_file;
                $asset->thumbnail_file = null;
            }

            if ($asset->kind !== MediaAssetKind::Content) {
                $asset->content_id = null;
            }

            $assetChanged = $asset->isDirty();
            $asset->synced_at = $syncedAt;
            $asset->save();
            $sourcesChanged = $this->syncSources($asset, $video);

            $outcome = match (true) {
                $isNew => 'created',
                $assetChanged || $sourcesChanged => 'updated',
                default => 'unchanged',
            };
            $counts[$outcome]++;
        }

        $this->catalogCsv->write();

        return $counts;
    }

    /**
     * @param  array{hls_url: string|null, mp4_url: string|null, mp4_resolution: string|null}  $video
     */
    private function syncSources(MediaAsset $asset, array $video): bool
    {
        $desired = [];

        if ($video['hls_url'] !== null) {
            $desired['hls'] = [
                'url' => $video['hls_url'],
                'mime_type' => 'application/x-mpegURL',
                'resolution' => 'adaptive',
                'is_default' => true,
                'sort_order' => 10,
            ];
        }

        if ($video['mp4_url'] !== null) {
            $desired['mp4'] = [
                'url' => $video['mp4_url'],
                'mime_type' => 'video/mp4',
                'resolution' => $video['mp4_resolution'],
                'is_default' => $video['hls_url'] === null,
                'sort_order' => 20,
            ];
        }

        /** @var Collection<string, MediaSource> $sources */
        $sources = $asset->relationLoaded('sources')
            ? $asset->getRelation('sources')->keyBy('source_key')
            : collect();
        $changed = false;

        foreach ($desired as $sourceKey => $attributes) {
            $source = $sources->get($sourceKey);

            if ($source === null) {
                $asset->sources()->create(['source_key' => $sourceKey, ...$attributes]);
                $changed = true;

                continue;
            }

            $source->fill($attributes);

            if ($source->isDirty()) {
                $source->save();
                $changed = true;
            }
        }

        foreach ($sources as $sourceKey => $source) {
            if (! array_key_exists($sourceKey, $desired)) {
                $source->delete();
                $changed = true;
            }
        }

        return $changed;
    }
}
