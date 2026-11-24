<?php

namespace App\Actions;

use App\Models\MediaAsset;
use App\Support\VimeoApiClient;
use App\Support\VimeoPlayback;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Carbon;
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
     * @param  (Closure(string, MediaAsset, string): void)|null  $report  Receives each video's outcome ('refreshed', 'failed' or 'skipped') and detail.
     */
    public function __invoke(?array $seededIds = null, ?Closure $report = null): int
    {
        return Cache::lock(VimeoPlayback::LockKey, 3600)->block(5, fn (): int => $this->refresh($seededIds, report: $report));
    }

    /** @param (Closure(string, MediaAsset, string): void)|null $report */
    public function refreshIfDue(?Closure $report = null): ?int
    {
        return Cache::lock(VimeoPlayback::LockKey, 3600)->block(5, function () use ($report): ?int {
            if (Cache::has(self::ScheduledSuccessKey)) {
                return null;
            }

            // Count hourly slots so cron startup jitter doesn't add an extra hour.
            $nextRun = now()->startOfHour()->addHours(self::ScheduledIntervalHours);
            $refreshed = $this->refresh(null, self::ScheduledIntervalHours + 2, $report);

            if (! Cache::put(self::ScheduledSuccessKey, $nextRun->toIso8601String(), $nextRun)) {
                throw new RuntimeException('Could not record the successful Vimeo playback renewal.');
            }

            return $refreshed;
        });
    }

    public function nextScheduledRenewal(): ?Carbon
    {
        $nextRun = Cache::get(self::ScheduledSuccessKey);

        return is_string($nextRun) ? Carbon::parse($nextRun) : null;
    }

    /**
     * @param  list<int>|null  $seededIds
     * @param  (Closure(string, MediaAsset, string): void)|null  $report
     */
    private function refresh(?array $seededIds, int $expiryWindowHours = 2, ?Closure $report = null): int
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

        $report ??= function (): void {};
        $refreshed = 0;
        $failed = [];
        $assets->chunkById(VimeoApiClient::PlaybackBatchSize, function (Collection $assets) use (&$refreshed, &$failed, $report): void {
            $videos = $this->api->playbackBatch($assets->pluck('vimeo_video_id')->all());

            foreach ($assets as $asset) {
                $video = $videos[$asset->vimeo_video_id] ?? null;
                if ($video === null) {
                    $failed[] = $asset->vimeo_video_id;
                    $report('failed', $asset, 'Vimeo did not return this video.');

                    continue;
                }

                $playback = VimeoPlayback::normalize($video);
                $status = is_string($video['status'] ?? null) ? $video['status'] : 'unknown';
                if ($playback['hls_url'] === null && $playback['mp4_url'] === null) {
                    if ($asset->sources->isNotEmpty() || ($video['status'] ?? null) === 'available' || ! isset($video['status'])) {
                        $failed[] = $asset->vimeo_video_id;
                        $report('failed', $asset, "no playable links (Vimeo status: {$status}); existing links kept.");
                    } else {
                        $report('skipped', $asset, "no playable links yet (Vimeo status: {$status}).");
                    }

                    continue;
                }

                DB::transaction(fn (): bool => VimeoPlayback::syncSources($asset, $playback, touchUnchanged: true));
                $refreshed++;
                $report('refreshed', $asset, self::describeLinks($playback));
            }
        });

        if ($failed !== []) {
            throw new RuntimeException('Vimeo did not return playable sources for video(s): '.implode(', ', $failed).'.');
        }

        return $refreshed;
    }

    /** @param array{hls_url: string|null, hls_expires_at: Carbon|null, mp4_url: string|null, mp4_expires_at: Carbon|null} $playback */
    private static function describeLinks(array $playback): string
    {
        $links = [];
        foreach (['hls' => 'HLS', 'mp4' => 'MP4'] as $key => $label) {
            if ($playback["{$key}_url"] !== null) {
                $expiresAt = $playback["{$key}_expires_at"];
                $links[] = $label.' '.($expiresAt === null ? 'expiry not reported' : 'expires '.$expiresAt->copy()->utc()->format('Y-m-d H:i:s T'));
            }
        }

        return implode(', ', $links).'.';
    }
}
