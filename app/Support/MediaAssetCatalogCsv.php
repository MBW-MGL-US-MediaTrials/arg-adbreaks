<?php

declare(strict_types=1);

namespace App\Support;

use App\MediaAssetKind;
use App\Models\MediaAsset;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\File;
use RuntimeException;
use Throwable;

/**
 * The committed snapshot of the approved catalog: Vimeo identity, metadata and app-owned fields.
 * Playback links are runtime data and never written here (decision 0006).
 */
class MediaAssetCatalogCsv
{
    public const string FileName = '010_media_assets.csv';

    public const array Columns = [
        'vimeo_video_id',
        'kind',
        'title',
        'vimeo_name',
        'vimeo_folder_path',
        'duration_seconds',
        'vimeo_status',
        'vimeo_modified_at',
        'is_active',
        'is_missing_from_vimeo',
    ];

    public function path(): string
    {
        return rtrim((string) config('dev.seed_data_path'), '/').'/'.self::FileName;
    }

    /**
     * @throws RuntimeException
     */
    public function write(): void
    {
        $path = $this->path();
        $temporary = $path.'.'.bin2hex(random_bytes(6)).'.tmp';

        try {
            File::ensureDirectoryExists(dirname($path));
            $handle = fopen($temporary, 'xb');

            if ($handle === false) {
                throw new RuntimeException("Could not create {$temporary}.");
            }

            try {
                fputcsv($handle, self::Columns, escape: '');

                MediaAsset::query()
                    ->orderBy('kind')
                    ->orderBy('vimeo_video_id')
                    ->each(function (MediaAsset $asset) use ($handle): void {
                        fputcsv($handle, [
                            $asset->vimeo_video_id,
                            $asset->kind->value,
                            $asset->title,
                            $asset->vimeo_name,
                            $asset->vimeo_folder_path,
                            $asset->duration_seconds,
                            $asset->vimeo_status,
                            $asset->vimeo_modified_at?->toImmutable()->utc()->toIso8601ZuluString(),
                            $asset->is_active ? 1 : 0,
                            $asset->is_missing_from_vimeo ? 1 : 0,
                        ], escape: '');
                    });
            } finally {
                fclose($handle);
            }

            if (! rename($temporary, $path)) {
                throw new RuntimeException("Could not replace {$path}.");
            }
        } catch (Throwable $exception) {
            File::delete($temporary);

            throw new RuntimeException('Could not write the catalog seed file '.self::FileName.": {$exception->getMessage()}", previous: $exception);
        }
    }

    /**
     * @return list<array{vimeo_video_id: int, kind: MediaAssetKind, title: string, vimeo_name: string, vimeo_folder_path: string, duration_seconds: string|null, vimeo_status: string, vimeo_modified_at: CarbonImmutable|null, is_active: bool, is_missing_from_vimeo: bool}>
     *
     * @throws RuntimeException
     */
    public function read(): array
    {
        $path = $this->path();

        if (! is_file($path)) {
            return [];
        }

        $handle = fopen($path, 'rb');

        if ($handle === false) {
            throw new RuntimeException("Could not open {$path}.");
        }

        try {
            $header = fgetcsv($handle, escape: '');

            if ($header !== self::Columns) {
                throw new RuntimeException(self::FileName.' line 1: expected the header '.implode(',', self::Columns).'.');
            }

            $rows = [];
            $seen = [];
            $line = 1;

            while (($values = fgetcsv($handle, escape: '')) !== false) {
                $line++;

                if ($values === [null]) {
                    continue;
                }

                $row = $this->row($values, $line);

                if (isset($seen[$row['vimeo_video_id']])) {
                    throw new RuntimeException(self::FileName." line {$line}: Vimeo video {$row['vimeo_video_id']} is already listed on line {$seen[$row['vimeo_video_id']]}.");
                }

                $seen[$row['vimeo_video_id']] = $line;
                $rows[] = $row;
            }

            return $rows;
        } finally {
            fclose($handle);
        }
    }

    /**
     * @param  list<string|null>  $values
     * @return array{vimeo_video_id: int, kind: MediaAssetKind, title: string, vimeo_name: string, vimeo_folder_path: string, duration_seconds: string|null, vimeo_status: string, vimeo_modified_at: CarbonImmutable|null, is_active: bool, is_missing_from_vimeo: bool}
     */
    private function row(array $values, int $line): array
    {
        $fail = fn (string $message): never => throw new RuntimeException(self::FileName." line {$line}: {$message}");

        if (count($values) !== count(self::Columns)) {
            $fail('expected '.count(self::Columns).' columns, found '.count($values).'.');
        }

        $row = array_combine(self::Columns, array_map(fn (?string $value): string => (string) $value, $values));

        if (! ctype_digit($row['vimeo_video_id']) || (int) $row['vimeo_video_id'] < 1) {
            $fail('vimeo_video_id must be a positive whole number.');
        }

        $kind = MediaAssetKind::tryFrom($row['kind'])
            ?? $fail('kind must be one of: '.implode(', ', array_column(MediaAssetKind::cases(), 'value')).'.');

        foreach (['title', 'vimeo_name', 'vimeo_folder_path', 'vimeo_status'] as $column) {
            if (trim($row[$column]) === '') {
                $fail("{$column} must not be empty.");
            }
        }

        if ($row['duration_seconds'] !== '' && (! is_numeric($row['duration_seconds']) || (float) $row['duration_seconds'] < 0)) {
            $fail('duration_seconds must be empty or a non-negative number.');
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
            'title' => $row['title'],
            'vimeo_name' => $row['vimeo_name'],
            'vimeo_folder_path' => $row['vimeo_folder_path'],
            'duration_seconds' => $row['duration_seconds'] === '' ? null : $row['duration_seconds'],
            'vimeo_status' => $row['vimeo_status'],
            'vimeo_modified_at' => $modifiedAt,
            'is_active' => $row['is_active'] === '1',
            'is_missing_from_vimeo' => $row['is_missing_from_vimeo'] === '1',
        ];
    }
}
