<?php

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Support\Facades\File;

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
        config(['dev.seed_data_path' => $this->seedDataPath]);
        $this->beforeApplicationDestroyed(fn () => File::deleteDirectory($this->seedDataPath));
    }
}
