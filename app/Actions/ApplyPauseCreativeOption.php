<?php

declare(strict_types=1);

namespace App\Actions;

use App\Models\PauseCreative;
use App\Support\PauseCreativeCsv;
use App\Support\PauseCreativeOption;
use App\Support\PauseCreativeOptions;
use Illuminate\Http\UploadedFile;
use RuntimeException;

/**
 * Makes a standard pause Creative design option live: its image and fill colour replace the pause Creative's,
 * through the same save as the Pause Creatives tab.
 */
class ApplyPauseCreativeOption
{
    public function __construct(
        private SavePauseCreative $savePause,
        private PauseCreativeOptions $options,
        private PauseCreativeCsv $pauseCsv,
    ) {}

    /**
     * @throws RuntimeException When the pause Creative is missing or the save cannot be read back.
     */
    public function handle(PauseCreativeOption $option): PauseCreative
    {
        $pause = PauseCreative::query()->where('key', $option->pauseCreativeKey)->first()
            ?? throw new RuntimeException("Pause Creative {$option->pauseCreativeKey} does not exist. Seed or add it first.");

        $source = $this->options->imagePath($option);
        $image = new UploadedFile($source, $option->imageFile, null, null, true);

        return $this->savePause->handle(
            $pause,
            ['label' => $pause->label, 'fill_color' => $option->fillColor],
            $image,
            function (PauseCreative $saved) use ($option, $source): void {
                $stored = PauseCreative::query()->findOrFail($saved->id);
                $row = collect($this->pauseCsv->read())->firstWhere('key', $stored->key);
                $live = $this->pauseCsv->imagePath($stored->image_file);

                if ($stored->fill_color !== $option->fillColor
                    || $row === null
                    || $row['image_file'] !== $stored->image_file
                    || $row['fill_color'] !== $option->fillColor
                    || ! is_file($live)
                    || hash_file('sha256', $live) !== hash_file('sha256', $source)) {
                    throw new RuntimeException("{$option->id} did not save as expected. Nothing was changed.");
                }
            },
        );
    }
}
