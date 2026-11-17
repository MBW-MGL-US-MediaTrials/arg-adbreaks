<?php

declare(strict_types=1);

namespace App\Support;

use App\Models\CreativePod;
use Closure;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * The committed Creative pods, keyed by their generated ULID.
 *
 * @extends SeedCsv<array{line: int, key: string, description: string}>
 */
class CreativePodCsv extends SeedCsv
{
    public const string FileName = '060_creative_pods.csv';

    public const array Columns = [
        'key',
        'description',
    ];

    public function fileName(): string
    {
        return self::FileName;
    }

    public function columns(): array
    {
        return self::Columns;
    }

    /**
     * @throws RuntimeException
     */
    public function write(): void
    {
        $this->writeRows(
            CreativePod::query()
                ->orderBy('key')
                ->lazy()
                ->map(fn (CreativePod $pod): array => [$pod->key, $pod->description]),
        );
    }

    /**
     * @return list<array{line: int, key: string, description: string}>
     *
     * @throws RuntimeException
     */
    public function read(): array
    {
        $seenKeys = [];
        $seenDescriptions = [];

        return $this->readRows(function (array $row, int $line, Closure $fail) use (&$seenKeys, &$seenDescriptions): array {
            if (! self::isKey($row['key'])) {
                $fail('key must be a lowercase ULID.');
            }

            if (isset($seenKeys[$row['key']])) {
                $fail("key {$row['key']} is listed more than once.");
            }

            $description = trim($row['description']);

            if ($description === '') {
                $fail('description must not be blank.');
            }

            if (isset($seenDescriptions[mb_strtolower($description)])) {
                $fail("description {$description} is listed more than once.");
            }

            $seenKeys[$row['key']] = true;
            $seenDescriptions[mb_strtolower($description)] = true;

            return ['line' => $line, 'key' => $row['key'], 'description' => $description];
        });
    }

    /**
     * @return Closure(string): never
     */
    public function failureAt(int $line): Closure
    {
        return $this->failure($line);
    }

    public static function isKey(string $value): bool
    {
        return Str::isUlid($value) && $value === strtolower($value);
    }
}
