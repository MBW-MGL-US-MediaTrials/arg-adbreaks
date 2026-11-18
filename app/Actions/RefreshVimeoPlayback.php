<?php

namespace App\Actions;

use App\Models\MediaAsset;
use App\Support\VimeoApiClient;
use App\Support\VimeoPlayback;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class RefreshVimeoPlayback
{
    private const int ScheduledIntervalHours = 12;

    private const string ScheduledSuccessKey = 'vimeo-playback-scheduled-success';

    public function __construct(private VimeoApiClient $api) {}

    /**
     * @param  list<int>|null  $seededIds  When seeding, refresh these IDs regardless of expiry.
     */
    public function __invoke(?array $seededIds = null): int
    {
        return Cache::lock(VimeoPlayback::LockKey, 3600)->block(5, fn (): int => $this->refresh($seededIds));
    }

    public function refreshIfDue(): ?int
    {
        return Cache::lock(VimeoPlayback::LockKey, 3600)->block(5, function (): ?int {
            if (Cache::has(self::ScheduledSuccessKey)) {
                return null;
            }

            // Count hourly slots so cron startup jitter doesn't add an extra hour.
            $nextRun = now()->startOfHour()->addHours(self::ScheduledIntervalHours);
            $refreshed = $this->refresh(null, self::ScheduledIntervalHours + 2);

            if (! Cache::put(self::ScheduledSuccessKey, true, $nextRun)) {
                throw new RuntimeException('Could not record the successful Vimeo playback renewal.');
            }

            return $refreshed;
        });
    }

    /** @param list<int>|null $seededIds */
    private function refresh(?array $seededIds, int $expiryWindowHours = 2): int
    {
        $assets = MediaAsset::query()->with('sources')->where('is_missing_from_vimeo', false);

        if ($seededIds !== null) {
            $assets->whereIntegerInRaw('vimeo_video_id', $seededIds);
        } else {
            $expiringBy = now()->addHours($expiryWindowHours);
            $lastCheckedBy = now()->subHours(6);

            $assets->where(function (Builder $query) use ($expiringBy, $lastCheckedBy): void {
                $query->whereDoesntHave('sources')
                    ->orWhereHas('sources', function (Builder $sources) use ($expiringBy, $lastCheckedBy): void {
                        $sources->where('expires_at', '<=', $expiringBy)
                            ->orWhere(fn (Builder $unknown) => $unknown->whereNull('expires_at')->where('updated_at', '<=', $lastCheckedBy));
                    });
            });
        }

        $refreshed = 0;
        $failed = [];
        $assets->chunkById(VimeoApiClient::PlaybackBatchSize, function (Collection $assets) use (&$refreshed, &$failed): void {
            $videos = $this->api->playbackBatch($assets->pluck('vimeo_video_id')->all());

            foreach ($assets as $asset) {
                $video = $videos[$asset->vimeo_video_id] ?? null;
                if ($video === null) {
                    $failed[] = $asset->vimeo_video_id;

                    continue;
                }

                $playback = VimeoPlayback::normalize($video);
                if ($playback['hls_url'] === null && $playback['mp4_url'] === null) {
                    if ($asset->sources->isNotEmpty() || ($video['status'] ?? null) === 'available' || ! isset($video['status'])) {
                        $failed[] = $asset->vimeo_video_id;
                    }

                    continue;
                }

                DB::transaction(fn (): bool => VimeoPlayback::syncSources($asset, $playback, touchUnchanged: true));
                $refreshed++;
            }
        });

        if ($failed !== []) {
            throw new RuntimeException('Vimeo did not return playable sources for video(s): '.implode(', ', $failed).'.');
        }

        return $refreshed;
    }
}
