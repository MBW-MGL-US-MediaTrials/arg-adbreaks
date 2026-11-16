<?php

declare(strict_types=1);

namespace App\Actions;

use App\Models\PauseCreative;
use App\Support\PauseCreativeCsv;
use App\Support\SeedFiles;
use Illuminate\Support\Facades\File;
use RuntimeException;

/**
 * Removes an unused pause Creative from the database, the committed CSV, and the committed images.
 */
class DeletePauseCreative
{
    public function __construct(private PauseCreativeCsv $pauseCsv) {}

    /**
     * @throws RuntimeException When the CSV cannot be written.
     */
    public function handle(PauseCreative $pause): void
    {
        SeedFiles::exclusively(function () use ($pause): void {
            SeedFiles::transaction([$this->pauseCsv->path()], function () use ($pause): void {
                $pause->delete();
                $this->pauseCsv->write();
            });

            File::delete($this->pauseCsv->imagePath($pause->image_file));
        });
    }
}
