<?php

declare(strict_types=1);

namespace App\Support;

use App\ApprovedContent;
use App\Models\ContentThumbnail;
use Closure;
use RuntimeException;

/**
 * The committed thumbnail candidates for each approved Content. Images are Vite source assets (decisions 0010 and 0011).
 *
 * @extends SeedCsv<array{line: int, content_id: ApprovedContent, file: string, source_url: string|null, is_assigned: bool}>
 */
class ContentThumbnailCsv extends SeedCsv
{
    public const string FileName = '015_content_thumbnails.csv';

    public const string ImageFolder = MediaAssetCatalogCsv::ThumbnailFolder;

    public const array Columns = [
        'content_id',
        'file',
        'source_url',
        'is_assigned',
    ];

    /**
     * A file inside the Content's own folder, such as `bridgerton/tmdb-e0RLhIUr.jpg`.
     */
    public const string FileNamePattern = '[A-Za-z0-9][A-Za-z0-9_-]*';

    public function fileName(): string
    {
        return self::FileName;
    }

    public function columns(): array
    {
        return self::Columns;
    }

    public function imagePath(string $file): string
    {
        return rtrim((string) config('dev.content_thumbnail_path'), '/').'/'.$file;
    }

    /**
     * @throws RuntimeException
     */
    public function write(): void
    {
        $this->writeRows(
            ContentThumbnail::query()
                ->orderBy('content_id')
                ->orderBy('file')
                ->lazy()
                ->map(fn (ContentThumbnail $thumbnail): array => [
                    $thumbnail->content_id->value,
                    $thumbnail->file,
                    $thumbnail->source_url,
                    $thumbnail->is_assigned ? 1 : 0,
                ]),
        );
    }

    /**
     * @return list<array{line: int, content_id: ApprovedContent, file: string, source_url: string|null, is_assigned: bool}>
     *
     * @throws RuntimeException
     */
    public function read(): array
    {
        $files = [];
        $assigned = [];

        $rows = $this->readRows(function (array $row, int $line, Closure $fail) use (&$files, &$assigned): array {
            $content = ApprovedContent::tryFrom($row['content_id'])
                ?? $fail("content_id {$row['content_id']} is not an approved Content.");

            $extensions = implode('|', SeedImage::Extensions);

            if (preg_match('/^'.preg_quote($content->value, '/').'\/'.self::FileNamePattern.'\.('.$extensions.')$/', $row['file']) !== 1) {
                $fail("file must be inside the {$content->value}/ folder with one of the extensions ".implode(', ', SeedImage::Extensions).'.');
            }

            if (isset($files[$row['file']])) {
                $fail("file {$row['file']} is listed more than once.");
            }

            if (! is_file($this->imagePath($row['file']))) {
                $fail("image {$row['file']} is not in the ".self::ImageFolder.' folder.');
            }

            if ($row['source_url'] !== '' && filter_var($row['source_url'], FILTER_VALIDATE_URL) === false) {
                $fail('source_url must be empty or a URL.');
            }

            if (! in_array($row['is_assigned'], ['0', '1'], true)) {
                $fail('is_assigned must be 0 or 1.');
            }

            if ($row['is_assigned'] === '1' && isset($assigned[$content->value])) {
                $fail("{$content->value} has more than one assigned thumbnail.");
            }

            $files[$row['file']] = true;

            if ($row['is_assigned'] === '1') {
                $assigned[$content->value] = true;
            }

            return [
                'line' => $line,
                'content_id' => $content,
                'file' => $row['file'],
                'source_url' => $row['source_url'] === '' ? null : $row['source_url'],
                'is_assigned' => $row['is_assigned'] === '1',
            ];
        });

        // The pause Creative needs an assigned thumbnail for every Content that has candidates.
        foreach ($rows as $row) {
            if (! isset($assigned[$row['content_id']->value])) {
                ($this->failure($row['line']))("{$row['content_id']->value} has candidates but none is assigned.");
            }
        }

        return $rows;
    }
}
