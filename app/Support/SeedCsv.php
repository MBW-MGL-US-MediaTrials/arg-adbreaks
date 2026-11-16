<?php

declare(strict_types=1);

namespace App\Support;

use Closure;
use Illuminate\Support\Facades\File;
use RuntimeException;
use Throwable;

/**
 * Atomic writing and line-numbered validation for committed seed CSVs (decision 0006).
 *
 * @template TRow of array<string, mixed>
 */
abstract class SeedCsv
{
    abstract public function fileName(): string;

    /**
     * @return list<string>
     */
    abstract public function columns(): array;

    public function path(): string
    {
        return rtrim((string) config('dev.seed_data_path'), '/').'/'.$this->fileName();
    }

    /**
     * Writes the rows, then reads the file back and fails unless it holds exactly what was written.
     *
     * @param  iterable<list<string|int|float|null>>  $rows
     *
     * @throws RuntimeException
     */
    protected function writeRows(iterable $rows): void
    {
        $path = $this->path();
        $temporary = $path.'.'.bin2hex(random_bytes(6)).'.tmp';
        $written = [$this->columns()];

        try {
            File::ensureDirectoryExists(dirname($path));
            $handle = fopen($temporary, 'xb');

            if ($handle === false) {
                throw new RuntimeException("Could not create {$temporary}.");
            }

            try {
                fputcsv($handle, $this->columns(), escape: '');

                foreach ($rows as $row) {
                    fputcsv($handle, $row, escape: '');
                    $written[] = array_map(fn (string|int|float|null $value): string => (string) $value, $row);
                }
            } finally {
                fclose($handle);
            }

            if (! rename($temporary, $path)) {
                throw new RuntimeException("Could not replace {$path}.");
            }

            if ($this->rawRows($path) !== $written) {
                throw new RuntimeException('the file read back does not match the rows written.');
            }
        } catch (Throwable $exception) {
            File::delete($temporary);

            throw new RuntimeException("Could not write the seed file {$this->fileName()}: {$exception->getMessage()}", previous: $exception);
        }
    }

    /**
     * @return list<list<string>>
     */
    private function rawRows(string $path): array
    {
        $handle = fopen($path, 'rb');

        if ($handle === false) {
            throw new RuntimeException("Could not reopen {$path}.");
        }

        try {
            $rows = [];

            while (($values = fgetcsv($handle, escape: '')) !== false) {
                $rows[] = array_map(fn (?string $value): string => (string) $value, $values);
            }

            return $rows;
        } finally {
            fclose($handle);
        }
    }

    /**
     * Reads every data row, passing each to $parse with a failure callback that names the file and line.
     *
     * @param  Closure(array<string, string>, int, Closure(string): never): TRow  $parse
     * @return list<TRow>
     *
     * @throws RuntimeException
     */
    protected function readRows(Closure $parse): array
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
            if (fgetcsv($handle, escape: '') !== $this->columns()) {
                throw new RuntimeException($this->fileName().' line 1: expected the header '.implode(',', $this->columns()).'.');
            }

            $rows = [];
            $line = 1;

            while (($values = fgetcsv($handle, escape: '')) !== false) {
                $line++;

                if ($values === [null]) {
                    continue;
                }

                $fail = $this->failure($line);

                if (count($values) !== count($this->columns())) {
                    $fail('expected '.count($this->columns()).' columns, found '.count($values).'.');
                }

                $rows[] = $parse(
                    array_combine($this->columns(), array_map(fn (?string $value): string => (string) $value, $values)),
                    $line,
                    $fail,
                );
            }

            return $rows;
        } finally {
            fclose($handle);
        }
    }

    /**
     * @return Closure(string): never
     */
    protected function failure(int $line): Closure
    {
        return fn (string $message): never => throw new RuntimeException($this->fileName()." line {$line}: {$message}");
    }
}
