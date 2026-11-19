<?php

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Vite;

abstract class TestCase extends BaseTestCase
{
    /**
     * Seed CSVs are committed setup; tests read and write a throwaway copy instead.
     */
    protected string $seedDataPath;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seedDataPath = sys_get_temp_dir().'/bxc-seed-data-'.bin2hex(random_bytes(6));
        config([
            'dev.seed_data_path' => $this->seedDataPath,
            'dev.pause_creative_image_path' => $this->seedDataPath.'/pause-creatives',
            'dev.pause_creative_option_path' => $this->seedDataPath.'/pause-creative-options',
            'dev.content_thumbnail_path' => $this->seedDataPath.'/content-thumbnails',
        ]);
        $hotFile = $this->seedDataPath.'.hot';
        Vite::useHotFile($hotFile);
        File::put($hotFile, 'http://vite.test:5173');
        $this->beforeApplicationDestroyed(fn () => File::delete($hotFile));
        $this->beforeApplicationDestroyed(fn () => File::deleteDirectory($this->seedDataPath));
    }
}
