<?php

declare(strict_types=1);

namespace App\Support;

use Closure;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\File;
use RuntimeException;

/**
 * Saves a committed image under resources/images together with the seed CSVs that name it (decision 0010).
 */
final class SeedImage
{
    public const array Extensions = ['jpg', 'png', 'webp'];

    public const array MimeTypes = ['image/jpeg', 'image/png', 'image/webp'];

    public static function extension(UploadedFile $image): string
    {
        return match ($image->getMimeType()) {
            'image/jpeg' => 'jpg',
            'image/png' => 'png',
            'image/webp' => 'webp',
            default => throw new RuntimeException('Images must be JPEG, PNG, or WebP.'),
        };
    }

    /**
     * Runs $save and writes $image to $target as one seed-file transaction, then removes a replaced file with another name.
     * Without an image, only $save runs. The image is staged first, so a failed save leaves every file as it was.
     *
     * @param  list<string>  $files  Seed files that $save rewrites.
     * @param  Closure(): void  $save  Writes the database rows and the CSVs.
     * @param  (Closure(): void)|null  $verify  Reads the saved rows and files back once the image is in place; throws on a mismatch.
     *
     * @throws RuntimeException When the image or a seed file cannot be written.
     */
    public static function save(?UploadedFile $image, string $target, ?string $previous, array $files, Closure $save, ?Closure $verify = null): void
    {
        $staged = null;

        if ($image !== null) {
            $staged = $target.'.'.bin2hex(random_bytes(6)).'.tmp';
            File::ensureDirectoryExists(dirname($staged));

            if (! File::copy((string) $image->getRealPath(), $staged)) {
                throw new RuntimeException('Could not stage the image '.basename($target).'.');
            }
        }

        try {
            // The old image is removed under the same lock, so a later save cannot write it back first.
            SeedFiles::exclusively(function () use ($files, $save, $verify, $staged, $target, $previous): void {
                SeedFiles::transaction($staged === null ? $files : [...$files, $target], function () use ($save, $verify, $staged, $target): void {
                    $save();

                    if ($staged !== null && ! rename($staged, $target)) {
                        throw new RuntimeException('Could not save the image '.basename($target).'.');
                    }

                    if ($verify !== null) {
                        $verify();
                    }
                });

                if ($staged !== null && $previous !== null && $previous !== $target) {
                    File::delete($previous);
                }
            });
        } finally {
            if ($staged !== null) {
                File::delete($staged);
            }
        }
    }
}
