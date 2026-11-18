<?php

declare(strict_types=1);

namespace App\Support;

use App\ApprovedContent;
use App\MediaAssetKind;
use App\Models\MediaAsset;
use Carbon\CarbonImmutable;
use Closure;
use RuntimeException;
use Throwable;

/**
 * The committed snapshot of the approved catalog: Vimeo identity, metadata and app-owned fields.
 * Playback links are runtime data and never written here (decision 0006).
 *
 * @extends SeedCsv<array{vimeo_video_id: int, kind: MediaAssetKind, content_id: ApprovedContent|null, title: string, thumbnail_file: string|null, vimeo_name: string, vimeo_folder_path: string, duration_seconds: string|null, frame_rate: string|null, vimeo_status: string, vimeo_modified_at: CarbonImmutable|null, is_active: bool, is_missing_from_vimeo: bool}>
 */
class MediaAssetCatalogCsv extends SeedCsv
{
    public const string FileName = '010_media_assets.csv';

    public const string ThumbnailFolder = 'resources/images/content-thumbnails';

    public const array Columns = [
        'vimeo_video_id',
        'kind',
        'content_id',
        'title',
        'thumbnail_file',
        'vimeo_name',
        'vimeo_folder_path',
        'duration_seconds',
        'frame_rate',
        'vimeo_status',
        'vimeo_modified_at',
        'is_active',
        'is_missing_from_vimeo',
    ];

    public function fileName(): string
    {
        return self::FileName;
    }

    public function columns(): array
    {
        return self::Columns;
    }

    public function thumbnailPath(string $thumbnailFile): string
    {
        return rtrim((string) config('dev.content_thumbnail_path'), '/').'/'.$thumbnailFile;
    }

    /**
     * @throws RuntimeException
     */
    public function write(): void
    {
        $this->writeRows(
            MediaAsset::query()
                ->orderBy('kind')
                ->orderBy('vimeo_video_id')
                ->lazy()
                ->map(fn (MediaAsset $asset): array => [
                    $asset->vimeo_video_id,
                    $asset->kind->value,
                    $asset->content_id?->value,
                    $asset->title,
                    $asset->thumbnail_file,
                    $asset->vimeo_name,
                    $asset->vimeo_folder_path,
                    $asset->duration_seconds,
                    $asset->frame_rate,
                    $asset->vimeo_status,
                    $asset->vimeo_modified_at?->toImmutable()->utc()->toIso8601ZuluString(),
                    $asset->is_active ? 1 : 0,
                    $asset->is_missing_from_vimeo ? 1 : 0,
                ]),
        );
    }

    /**
     * @return list<array{vimeo_video_id: int, kind: MediaAssetKind, content_id: ApprovedContent|null, title: string, thumbnail_file: string|null, vimeo_name: string, vimeo_folder_path: string, duration_seconds: string|null, frame_rate: string|null, vimeo_status: string, vimeo_modified_at: CarbonImmutable|null, is_active: bool, is_missing_from_vimeo: bool}>
     *
     * @throws RuntimeException
     */
    public function read(): array
    {
        $seen = [];
        $contentIdLines = [];

        return $this->readRows(function (array $row, int $line, Closure $fail) use (&$seen, &$contentIdLines): array {
            $row = $this->row($row, $fail);

            if (isset($seen[$row['vimeo_video_id']])) {
                $fail("Vimeo video {$row['vimeo_video_id']} is already listed on line {$seen[$row['vimeo_video_id']]}.");
            }

            if ($row['content_id'] !== null) {
                $contentId = $row['content_id']->value;

                if (isset($contentIdLines[$contentId])) {
                    $fail("content_id {$contentId} is already mapped on line {$contentIdLines[$contentId]}.");
                }

                $contentIdLines[$contentId] = $line;
            }

            if ($row['thumbnail_file'] !== null && ! is_file($this->thumbnailPath($row['thumbnail_file']))) {
                $fail("thumbnail {$row['thumbnail_file']} is not in the ".self::ThumbnailFolder.' folder.');
            }

            $seen[$row['vimeo_video_id']] = $line;

            return $row;
        });
    }

    /**
     * @param  array<string, string>  $row
     * @param  Closure(string): never  $fail
     * @return array{vimeo_video_id: int, kind: MediaAssetKind, content_id: ApprovedContent|null, title: string, thumbnail_file: string|null, vimeo_name: string, vimeo_folder_path: string, duration_seconds: string|null, frame_rate: string|null, vimeo_status: string, vimeo_modified_at: CarbonImmutable|null, is_active: bool, is_missing_from_vimeo: bool}
     */
    private function row(array $row, Closure $fail): array
    {
        if (! ctype_digit($row['vimeo_video_id']) || (int) $row['vimeo_video_id'] < 1) {
            $fail('vimeo_video_id must be a positive whole number.');
        }

        $kind = MediaAssetKind::tryFrom($row['kind'])
            ?? $fail('kind must be one of: '.implode(', ', array_column(MediaAssetKind::cases(), 'value')).'.');

        $contentId = null;

        if ($row['content_id'] !== '') {
            if ($kind !== MediaAssetKind::Content) {
                $fail('content_id must be empty for Creative.');
            }

            $contentId = ApprovedContent::tryFrom($row['content_id'])
                ?? $fail("content_id {$row['content_id']} is not on the approved Content list.");
        }

        foreach (['title', 'vimeo_name', 'vimeo_folder_path', 'vimeo_status'] as $column) {
            if (trim($row[$column]) === '') {
                $fail("{$column} must not be empty.");
            }
        }

        if ($row['thumbnail_file'] !== '') {
            if ($kind !== MediaAssetKind::Content) {
                $fail('thumbnail_file must be empty for Creative.');
            }

            $extensions = implode('|', SeedImage::Extensions);

            if (preg_match('/^'.$row['vimeo_video_id'].'\.('.$extensions.')$/', $row['thumbnail_file']) !== 1) {
                $fail("thumbnail_file must be {$row['vimeo_video_id']} with one of the extensions ".implode(', ', SeedImage::Extensions).'.');
            }
        }

        if ($row['duration_seconds'] !== '' && (! is_numeric($row['duration_seconds']) || (float) $row['duration_seconds'] < 0)) {
            $fail('duration_seconds must be empty or a non-negative number.');
        }

        if ($row['frame_rate'] !== '' && (! is_numeric($row['frame_rate']) || (float) $row['frame_rate'] <= 0)) {
            $fail('frame_rate must be empty or a positive number.');
        }

        $modifiedAt = null;

        if ($row['vimeo_modified_at'] !== '') {
            try {
                $modifiedAt = CarbonImmutable::createFromFormat(\DateTimeInterface::ATOM, str_replace('Z', '+00:00', $row['vimeo_modified_at']))
                    ?: $fail('vimeo_modified_at must be an ISO 8601 timestamp.');
            } catch (Throwable) {
                $fail('vimeo_modified_at must be an ISO 8601 timestamp.');
            }
        }

        foreach (['is_active', 'is_missing_from_vimeo'] as $column) {
            if (! in_array($row[$column], ['0', '1'], true)) {
                $fail("{$column} must be 0 or 1.");
            }
        }

        return [
            'vimeo_video_id' => (int) $row['vimeo_video_id'],
            'kind' => $kind,
            'content_id' => $contentId,
            'title' => $row['title'],
            'thumbnail_file' => $row['thumbnail_file'] === '' ? null : $row['thumbnail_file'],
            'vimeo_name' => $row['vimeo_name'],
            'vimeo_folder_path' => $row['vimeo_folder_path'],
            'duration_seconds' => $row['duration_seconds'] === '' ? null : $row['duration_seconds'],
            'frame_rate' => $row['frame_rate'] === '' ? null : $row['frame_rate'],
            'vimeo_status' => $row['vimeo_status'],
            'vimeo_modified_at' => $modifiedAt,
            'is_active' => $row['is_active'] === '1',
            'is_missing_from_vimeo' => $row['is_missing_from_vimeo'] === '1',
        ];
    }
}
