<?php

declare(strict_types=1);

namespace App\Support;

use App\Models\CreativePodLineup;
use Closure;
use RuntimeException;

/**
 * The committed Creative pod lineups, keyed by their generated ULID.
 *
 * @extends SeedCsv<array{line: int, key: string, description: string}>
 */
class CreativePodLineupCsv extends SeedCsv
{
    public const string FileName = '080_creative_pod_lineups.csv';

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
            CreativePodLineup::query()
                ->orderBy('key')
                ->lazy()
                ->map(fn (CreativePodLineup $lineup): array => [$lineup->key, $lineup->description]),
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
            if (! CreativePodCsv::isKey($row['key'])) {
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
}
