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
 *
 * Every save holds one host-wide lock from its snapshot until it commits or restores, so a failing save cannot restore a stale
 * snapshot over a save that committed in between. The lock is a file lock, so web, queue and CLI saves share it.
 */
class SeedFiles
{
    private static int $lockDepth = 0;

    /** @var resource|null */
    private static $lockHandle = null;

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
        return self::exclusively(fn (): mixed => self::transactionWhileLocked($paths, $callback));
    }

    /**
     * Holds the seed-file lock while the callback runs, for work that must follow a save before another save starts.
     * Nested calls in the same process reuse the lock.
     *
     * @template TResult
     *
     * @param  Closure(): TResult  $callback
     * @return TResult
     *
     * @throws RuntimeException When another save holds the lock for longer than the timeout.
     */
    public static function exclusively(Closure $callback): mixed
    {
        if (self::$lockDepth === 0) {
            self::acquireLock();
        }

        self::$lockDepth++;

        try {
            return $callback();
        } finally {
            self::$lockDepth--;

            if (self::$lockDepth === 0) {
                self::releaseLock();
            }
        }
    }

    /**
     * @template TResult
     *
     * @param  list<string>  $paths
     * @param  Closure(): TResult  $callback
     * @return TResult
     */
    private static function transactionWhileLocked(array $paths, Closure $callback): mixed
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

    public static function lockPath(): string
    {
        return storage_path('framework/cache/seed-files.lock');
    }

    private static function acquireLock(): void
    {
        $path = self::lockPath();
        File::ensureDirectoryExists(dirname($path));
        $handle = fopen($path, 'c');

        if ($handle === false) {
            throw new RuntimeException("Could not open the seed-file lock {$path}.");
        }

        $deadline = microtime(true) + (float) config('dev.seed_lock_timeout_seconds');

        while (! flock($handle, LOCK_EX | LOCK_NB)) {
            if (microtime(true) >= $deadline) {
                fclose($handle);

                throw new RuntimeException('Another setup save is still running, so nothing was saved. Try again.');
            }

            usleep(100_000);
        }

        self::$lockHandle = $handle;
    }

    private static function releaseLock(): void
    {
        if (self::$lockHandle !== null) {
            flock(self::$lockHandle, LOCK_UN);
            fclose(self::$lockHandle);
            self::$lockHandle = null;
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
