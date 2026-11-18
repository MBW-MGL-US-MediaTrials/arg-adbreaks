<?php

namespace App\Support;

use App\Models\MediaAsset;
use Illuminate\Support\Carbon;
use RuntimeException;

class VimeoPlayback
{
    public const string LockKey = 'vimeo-playback-write';

    /**
     * @param  array<string, mixed>  $video
     * @return array{frame_rate: float|null, hls_url: string|null, hls_expires_at: Carbon|null, mp4_url: string|null, mp4_expires_at: Carbon|null, mp4_resolution: string|null}
     */
    public static function normalize(array $video): array
    {
        $play = $video['play'] ?? [];
        $hls = $play['hls'] ?? [];
        $progressive = collect($play['progressive'] ?? []);
        $frameRate = $progressive
            ->map(fn (mixed $file): mixed => is_array($file) ? ($file['fps'] ?? null) : null)
            ->filter(fn (mixed $fps): bool => is_numeric($fps) && (float) $fps > 0)
            ->map(fn (int|float|string $fps): float => (float) $fps)
            ->max();
        $mp4 = $progressive
            ->filter(fn (mixed $file): bool => is_array($file)
                && is_numeric($file['height'] ?? null)
                && filled($file['link'] ?? null)
                && is_string($file['link']))
            ->sortByDesc(fn (array $file): int => (int) $file['height'])
            ->first() ?? [];

        return [
            'frame_rate' => $frameRate,
            'hls_url' => is_string($hls['link'] ?? null) && filled($hls['link']) ? $hls['link'] : null,
            'hls_expires_at' => self::expiry($hls['link_expiration_time'] ?? null),
            'mp4_url' => $mp4['link'] ?? null,
            'mp4_expires_at' => self::expiry($mp4['link_expiration_time'] ?? null),
            'mp4_resolution' => is_string($mp4['rendition'] ?? null) ? $mp4['rendition'] : null,
        ];
    }

    /** @param array<string, mixed> $video */
    public static function syncSources(MediaAsset $asset, array $video, bool $touchUnchanged = false): bool
    {
        $desired = [];

        if ($video['hls_url'] !== null) {
            $desired['hls'] = [
                'url' => $video['hls_url'],
                'expires_at' => $video['hls_expires_at'],
                'mime_type' => 'application/x-mpegURL',
                'resolution' => 'adaptive',
                'is_default' => true,
                'sort_order' => 10,
            ];
        }

        if ($video['mp4_url'] !== null) {
            $desired['mp4'] = [
                'url' => $video['mp4_url'],
                'expires_at' => $video['mp4_expires_at'],
                'mime_type' => 'video/mp4',
                'resolution' => $video['mp4_resolution'],
                'is_default' => $video['hls_url'] === null,
                'sort_order' => 20,
            ];
        }

        $sources = $asset->relationLoaded('sources')
            ? $asset->sources->keyBy('source_key')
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
            } elseif ($touchUnchanged) {
                $source->touch();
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

    private static function expiry(mixed $value): ?Carbon
    {
        if ($value === null) {
            return null;
        }

        if (! is_string($value) || ! preg_match('/^\d{4}-\d{2}-\d{2}T/', $value)) {
            throw new RuntimeException('Vimeo returned an invalid playback link expiration time.');
        }

        return Carbon::parse($value)->utc();
    }
}
