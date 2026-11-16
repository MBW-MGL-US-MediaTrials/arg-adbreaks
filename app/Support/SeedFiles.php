<?php

declare(strict_types=1);

namespace App\Support;

use Closure;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use RuntimeException;
use Throwable;

/**
 * Runs a setup save in a database transaction and restores the committed seed files it touches if any part fails (decision 0006).
 */
class SeedFiles
{
    /**
     * @template TResult
     *
     * @param  list<string>  $paths  Every file the callback may write; each is restored to its earlier contents, or removed if it did not exist.
     * @param  Closure(): TResult  $callback
     * @return TResult
     *
     * @throws RuntimeException When a file cannot be restored after a failure.
     */
    public static function transaction(array $paths, Closure $callback): mixed
    {
        $earlier = [];

        foreach (array_unique($paths) as $path) {
            $earlier[$path] = is_file($path) ? File::get($path) : null;
        }

        try {
            return DB::transaction($callback);
        } catch (Throwable $exception) {
            $unrestored = [];

            foreach ($earlier as $path => $contents) {
                try {
                    self::restore($path, $contents);
                } catch (Throwable) {
                    $unrestored[] = basename($path);
                }
            }

            if ($unrestored !== []) {
                throw new RuntimeException('The save failed and '.implode(', ', $unrestored).' could not be restored: '.$exception->getMessage(), previous: $exception);
            }

            throw $exception;
        }
    }

    private static function restore(string $path, ?string $contents): void
    {
        if ($contents === null) {
            if (is_file($path) && ! File::delete($path)) {
                throw new RuntimeException("Could not remove {$path}.");
            }

            return;
        }

        if (is_file($path) && File::get($path) === $contents) {
            return;
        }

        $temporary = $path.'.'.bin2hex(random_bytes(6)).'.tmp';

        if (File::put($temporary, $contents) === false || ! rename($temporary, $path)) {
            File::delete($temporary);

            throw new RuntimeException("Could not restore {$path}.");
        }
    }
}
