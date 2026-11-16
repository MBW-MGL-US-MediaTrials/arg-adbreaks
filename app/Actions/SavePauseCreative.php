<?php

declare(strict_types=1);

namespace App\Actions;

use App\Models\PauseCreative;
use App\Support\PauseCreativeCsv;
use App\Support\SeedFiles;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\File;
use RuntimeException;
use Throwable;

/**
 * Saves a pause Creative, its committed image, and the committed CSV together (decision 0008).
 */
class SavePauseCreative
{
    public function __construct(private PauseCreativeCsv $pauseCsv) {}

    /**
     * @param  array{key?: string, label: string}  $attributes  The key is only set when the pause Creative is created.
     *
     * @throws RuntimeException When the image or the CSV cannot be written.
     */
    public function handle(PauseCreative $pause, array $attributes, ?UploadedFile $image): PauseCreative
    {
        $pause->fill($attributes);
        $previousImage = $pause->exists ? $pause->getOriginal('image_file') : null;
        $staged = null;

        if ($image !== null) {
            $pause->image_file = "{$pause->key}.".self::extension($image);
            // A same-named replacement changes no column, but the image URL is versioned by updated_at.
            $pause->updated_at = $pause->freshTimestamp();
            $staged = $this->pauseCsv->imagePath($pause->image_file).'.'.bin2hex(random_bytes(6)).'.tmp';
            File::ensureDirectoryExists(dirname($staged));

            if (! File::copy((string) $image->getRealPath(), $staged)) {
                throw new RuntimeException("Could not stage the image for {$pause->key}.");
            }
        }

        // The old image is removed under the same lock, so a later save cannot write it back first.
        SeedFiles::exclusively(function () use ($pause, $staged, $previousImage): void {
            $this->saveWhileLocked($pause, $staged);

            if ($previousImage !== null && $previousImage !== $pause->image_file) {
                File::delete($this->pauseCsv->imagePath($previousImage));
            }
        });

        return $pause;
    }

    private function saveWhileLocked(PauseCreative $pause, ?string $staged): void
    {
        try {
            $files = [$this->pauseCsv->path()];

            if ($staged !== null) {
                $files[] = $this->pauseCsv->imagePath($pause->image_file);
            }

            SeedFiles::transaction($files, function () use ($pause, $staged): void {
                $pause->save();
                $this->pauseCsv->write();

                if ($staged !== null && ! rename($staged, $this->pauseCsv->imagePath($pause->image_file))) {
                    throw new RuntimeException("Could not save the image {$pause->image_file}.");
                }
            });
        } catch (Throwable $exception) {
            if ($staged !== null) {
                File::delete($staged);
            }

            throw $exception;
        }
    }

    private static function extension(UploadedFile $image): string
    {
        return match ($image->getMimeType()) {
            'image/jpeg' => 'jpg',
            'image/png' => 'png',
            'image/webp' => 'webp',
            default => throw new RuntimeException('Pause Creative images must be JPEG, PNG, or WebP.'),
        };
    }
}
