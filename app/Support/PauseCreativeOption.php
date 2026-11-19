<?php

declare(strict_types=1);

namespace App\Support;

/**
 * One design proposed for a standard pause Creative, read from the committed options manifest.
 */
final readonly class PauseCreativeOption
{
    public function __construct(
        public string $id,
        public string $pauseCreativeKey,
        public string $palette,
        public string $layout,
        public string $imageFile,
        public string $fillColor,
        public bool $isLightBackground,
    ) {}
}
