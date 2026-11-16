<?php

declare(strict_types=1);

namespace App\Support;

use App\MediaAssetKind;
use RuntimeException;

class VimeoCatalogScanner
{
    private const string ItemFields = 'type,folder.uri,folder.name,video.uri,video.name,video.duration,video.status,video.modified_time';

    public function __construct(private VimeoApiClient $api) {}

    /**
     * @return list<array{kind: MediaAssetKind, vimeo_video_id: int, name: string, folders: list<string>, duration_seconds: int, frame_rate: float|null, status: string, modified_time: string|null, hls_url: string|null, mp4_url: string|null, mp4_resolution: string|null}>
     *
     * @throws RuntimeException
     */
    public function scan(): array
    {
        $folderUris = [
            'content' => config('services.vimeo.content_folder_uri'),
            'creative' => config('services.vimeo.creative_folder_uri'),
        ];

        foreach ($folderUris as $kind => $uri) {
            if (! is_string($uri) || trim($uri) === '') {
                throw new RuntimeException('VIMEO_'.strtoupper($kind).'_FOLDER_URI is not set.');
            }
        }

        if ($folderUris['content'] === $folderUris['creative']) {
            throw new RuntimeException('Vimeo Content and Creative folder URIs must be different.');
        }

        $videos = [];

        foreach ($folderUris as $kind => $uri) {
            $root = $this->api->get($uri, ['fields' => 'uri,name']);
            $this->collect($uri, [(string) $root['name']], MediaAssetKind::from($kind), $videos);
        }

        return array_values($videos);
    }

    /**
     * @param  list<string>  $folders
     * @param  array<int, array<string, mixed>>  $videos
     */
    private function collect(string $folderUri, array $folders, MediaAssetKind $kind, array &$videos): void
    {
        $path = "{$folderUri}/items";
        $query = ['per_page' => 100, 'fields' => self::ItemFields];

        while ($path !== null) {
            $page = $this->api->get($path, $query);

            if (! is_array($page['data'] ?? null)
                || ! is_array($page['paging'] ?? null)
                || ! array_key_exists('next', $page['paging'])
                || ($page['paging']['next'] !== null && ! is_string($page['paging']['next']))) {
                throw new RuntimeException("Vimeo folder {$folderUri} did not return a valid paginated item list.");
            }

            foreach ($page['data'] as $item) {
                if (($item['type'] ?? null) === 'folder') {
                    $this->collect($item['folder']['uri'], [...$folders, (string) $item['folder']['name']], $kind, $videos);
                } elseif (($item['type'] ?? null) === 'video') {
                    $video = $item['video'];
                    $id = (int) basename((string) $video['uri']);

                    if (isset($videos[$id])) {
                        throw new RuntimeException("Vimeo video {$id} appears more than once in the configured catalog folders.");
                    }

                    $playback = $this->api->get((string) $video['uri'], ['fields' => 'play']);
                    $videos[$id] = ['kind' => $kind, ...$this->video([...$video, 'play' => $playback['play'] ?? []], $folders)];
                }
            }

            $path = $page['paging']['next'];
            $query = [];
        }
    }

    /**
     * @param  array<string, mixed>  $video
     * @param  list<string>  $folders
     * @return array{vimeo_video_id: int, name: string, folders: list<string>, duration_seconds: int, frame_rate: float|null, status: string, modified_time: string|null, hls_url: string|null, mp4_url: string|null, mp4_resolution: string|null}
     */
    private function video(array $video, array $folders): array
    {
        $play = $video['play'] ?? [];
        $hlsUrl = is_string($play['hls']['link'] ?? null) ? $play['hls']['link'] : null;
        $progressive = collect($play['progressive'] ?? []);
        $frameRate = $progressive
            ->map(fn (mixed $file): mixed => is_array($file) ? ($file['fps'] ?? null) : null)
            ->filter(fn (mixed $fps): bool => is_numeric($fps) && (float) $fps > 0)
            ->map(fn (int|float|string $fps): float => (float) $fps)
            ->max();
        $mp4 = $progressive
            ->filter(fn (mixed $file): bool => is_array($file)
                && is_numeric($file['height'] ?? null)
                && is_string($file['link'] ?? null)
                && $file['link'] !== '')
            ->sortByDesc(fn (array $file): int => (int) $file['height'])
            ->first();

        return [
            'vimeo_video_id' => (int) basename((string) $video['uri']),
            'name' => (string) $video['name'],
            'folders' => $folders,
            'duration_seconds' => (int) ($video['duration'] ?? 0),
            'frame_rate' => $frameRate,
            'status' => (string) ($video['status'] ?? 'unknown'),
            'modified_time' => is_string($video['modified_time'] ?? null) ? $video['modified_time'] : null,
            'hls_url' => $hlsUrl,
            'mp4_url' => $mp4['link'] ?? null,
            'mp4_resolution' => is_string($mp4['rendition'] ?? null) ? $mp4['rendition'] : null,
        ];
    }
}
