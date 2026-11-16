<?php

declare(strict_types=1);

namespace App\Actions;

use App\Models\PauseCreative;
use App\Support\PauseCreativeCsv;
use App\Support\SeedImage;
use Illuminate\Http\UploadedFile;
use RuntimeException;

/**
 * Saves a pause Creative, its committed image, and the committed CSV together (decision 0008).
 */
class SavePauseCreative
{
    public function __construct(private PauseCreativeCsv $pauseCsv) {}

    /**
     * @param  array{key?: string, label: string, fill_color: string}  $attributes  The key is only set when the pause Creative is created.
     *
     * @throws RuntimeException When the image or the CSV cannot be written.
     */
    public function handle(PauseCreative $pause, array $attributes, ?UploadedFile $image): PauseCreative
    {
        $pause->fill($attributes);
        $previousImage = $pause->exists ? $pause->getOriginal('image_file') : null;

        if ($image !== null) {
            $pause->image_file = "{$pause->key}.".SeedImage::extension($image);
            // A same-named replacement must still update the setup's modification time.
            $pause->updated_at = $pause->freshTimestamp();
        }

        SeedImage::save(
            $image,
            $this->pauseCsv->imagePath($pause->image_file),
            $previousImage === null ? null : $this->pauseCsv->imagePath($previousImage),
            [$this->pauseCsv->path()],
            function () use ($pause): void {
                $pause->save();
                $this->pauseCsv->write();
            },
        );

        return $pause;
    }
}
