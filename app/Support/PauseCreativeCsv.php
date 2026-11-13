<?php

declare(strict_types=1);

namespace App\Support;

use App\Models\PauseCreative;
use Closure;
use RuntimeException;

/**
 * The committed pause Creatives. Each image file is committed in the pause-creatives folder beside the CSV (decision 0008).
 *
 * @extends SeedCsv<array{line: int, key: string, label: string, image_file: string}>
 */
class PauseCreativeCsv extends SeedCsv
{
    public const string FileName = '030_pause_creatives.csv';

    public const string ImageFolder = 'pause-creatives';

    public const array ImageExtensions = ['jpg', 'png', 'webp'];

    public const array Columns = [
        'key',
        'label',
        'image_file',
    ];

    public function fileName(): string
    {
        return self::FileName;
    }

    public function columns(): array
    {
        return self::Columns;
    }

    public function imagePath(string $imageFile): string
    {
        return rtrim((string) config('dev.seed_data_path'), '/').'/'.self::ImageFolder.'/'.$imageFile;
    }

    /**
     * @throws RuntimeException
     */
    public function write(): void
    {
        $this->writeRows(
            PauseCreative::query()
                ->orderBy('key')
                ->lazy()
                ->map(fn (PauseCreative $pause): array => [$pause->key, $pause->label, $pause->image_file]),
        );
    }

    /**
     * @return list<array{line: int, key: string, label: string, image_file: string}>
     *
     * @throws RuntimeException
     */
    public function read(): array
    {
        $seen = [];

        return $this->readRows(function (array $row, int $line, Closure $fail) use (&$seen): array {
            if (! SetupKey::isValid($row['key'])) {
                $fail('key must be '.SetupKey::Rule.'.');
            }

            if (SetupKey::hasBlockedWord($row['key'])) {
                $fail("key {$row['key']} contains a word that ad blockers match on.");
            }

            if (isset($seen[strtolower($row['key'])])) {
                $fail("key {$row['key']} is listed more than once.");
            }

            if (trim($row['label']) === '') {
                $fail('label must not be blank.');
            }

            $extensions = implode('|', self::ImageExtensions);

            if (preg_match('/^'.preg_quote($row['key'], '/').'\.('.$extensions.')$/', $row['image_file']) !== 1) {
                $fail("image_file must be {$row['key']} with one of the extensions ".implode(', ', self::ImageExtensions).'.');
            }

            $seen[strtolower($row['key'])] = true;

            return ['line' => $line, 'key' => $row['key'], 'label' => $row['label'], 'image_file' => $row['image_file']];
        });
    }

    /**
     * @return Closure(string): never
     */
    public function failureAt(int $line): Closure
    {
        return $this->failure($line);
    }
}
