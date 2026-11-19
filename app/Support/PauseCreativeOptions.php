<?php

declare(strict_types=1);

namespace App\Support;

use App\Models\PauseCreative;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Vite;
use RuntimeException;

/**
 * The committed design options for the standard pause Creatives and their manifest, rendered by
 * docs/reference/pause-creative/sources/render-review.cjs.
 */
class PauseCreativeOptions
{
    public const string ManifestFile = 'options.csv';

    public const string ImageFolder = 'resources/images/pause-creative-options';

    public const array Columns = ['id', 'pause_creative_key', 'palette', 'layout', 'image_file', 'fill_color', 'light_background'];

    /** @var Collection<string, PauseCreativeOption>|null */
    private ?Collection $options = null;

    /**
     * @return Collection<string, PauseCreativeOption> Keyed by option ID, in manifest order.
     *
     * @throws RuntimeException When the manifest or an image is missing or invalid.
     */
    public function all(): Collection
    {
        return $this->options ??= $this->read();
    }

    public function find(string $id): ?PauseCreativeOption
    {
        return $this->all()->get($id);
    }

    public function imagePath(PauseCreativeOption $option): string
    {
        return $this->directory().'/'.$option->imageFile;
    }

    public function imageUrl(PauseCreativeOption $option): string
    {
        return Vite::asset(self::ImageFolder.'/'.$option->imageFile);
    }

    /**
     * The option whose image is byte-for-byte the pause Creative's live image, if any.
     */
    public function liveOption(PauseCreative $pause, string $liveImagePath): ?PauseCreativeOption
    {
        if (! is_file($liveImagePath)) {
            return null;
        }

        $size = filesize($liveImagePath);
        $hash = null;

        return $this->all()
            ->where('pauseCreativeKey', $pause->key)
            ->first(function (PauseCreativeOption $option) use ($liveImagePath, $size, &$hash): bool {
                $path = $this->imagePath($option);

                if (filesize($path) !== $size) {
                    return false;
                }

                $hash ??= hash_file('sha256', $liveImagePath);

                return hash_file('sha256', $path) === $hash;
            });
    }

    private function directory(): string
    {
        return rtrim((string) config('dev.pause_creative_option_path'), '/');
    }

    /**
     * @return Collection<string, PauseCreativeOption>
     *
     * @throws RuntimeException
     */
    private function read(): Collection
    {
        $path = $this->directory().'/'.self::ManifestFile;
        $handle = is_file($path) ? fopen($path, 'r') : false;

        if ($handle === false) {
            throw new RuntimeException("Could not read {$path}.");
        }

        $options = collect();

        try {
            $header = fgetcsv($handle, escape: '');

            if ($header !== self::Columns) {
                throw new RuntimeException(self::ManifestFile.' must have the columns '.implode(', ', self::Columns).'.');
            }

            $line = 1;

            while (($row = fgetcsv($handle, escape: '')) !== false) {
                $line++;

                if ($row === [null]) {
                    continue;
                }

                if (count($row) !== count(self::Columns)) {
                    throw new RuntimeException(self::ManifestFile." line {$line} must have ".count(self::Columns).' values.');
                }

                if (! in_array($row[6], ['0', '1'], true)) {
                    throw new RuntimeException(self::ManifestFile." line {$line}: light_background must be 0 or 1.");
                }

                $option = new PauseCreativeOption($row[0], $row[1], $row[2], $row[3], $row[4], $row[5], $row[6] === '1');
                $this->validate($option, $line, $options);
                $options->put($option->id, $option);
            }
        } finally {
            fclose($handle);
        }

        return $options;
    }

    /**
     * @param  Collection<string, PauseCreativeOption>  $options
     *
     * @throws RuntimeException
     */
    private function validate(PauseCreativeOption $option, int $line, Collection $options): void
    {
        $fail = fn (string $message): never => throw new RuntimeException(self::ManifestFile." line {$line}: {$message}");

        if (preg_match('/^[A-Z][0-9]{2}$/', $option->id) !== 1) {
            $fail('id must be a capital letter and two digits, such as U07.');
        }

        if ($options->has($option->id)) {
            $fail("id {$option->id} is listed more than once.");
        }

        if (! SetupKey::isValid($option->pauseCreativeKey)) {
            $fail('pause_creative_key must be '.SetupKey::Rule.'.');
        }

        if (trim($option->palette) === '' || trim($option->layout) === '') {
            $fail('palette and layout must not be blank.');
        }

        if (preg_match('/^'.preg_quote($option->id, '/').'\.('.implode('|', SeedImage::Extensions).')$/', $option->imageFile) !== 1) {
            $fail("image_file must be {$option->id} with one of the extensions ".implode(', ', SeedImage::Extensions).'.');
        }

        if (! is_file($this->imagePath($option))) {
            $fail("{$option->imageFile} is missing.");
        }

        if (preg_match(PauseCreative::FillColorPattern, $option->fillColor) !== 1) {
            $fail('fill_color must be a lowercase hex colour such as #091125.');
        }
    }
}
