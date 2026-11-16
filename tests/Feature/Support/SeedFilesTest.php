<?php

namespace Tests\Feature\Support;

use App\Models\TestCell;
use App\Support\SeedFiles;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use RuntimeException;
use Tests\TestCase;

class SeedFilesTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_failed_save_restores_changed_files_removes_new_ones_and_rolls_back_the_database(): void
    {
        $directory = (string) config('dev.seed_data_path');
        File::ensureDirectoryExists($directory);
        $existing = "{$directory}/existing.csv";
        $created = "{$directory}/created.jpg";
        File::put($existing, "before\n");

        try {
            SeedFiles::transaction([$existing, $created], function () use ($existing, $created): void {
                TestCell::factory()->create();
                File::put($existing, "after\n");
                File::put($created, 'image');

                throw new RuntimeException('Read-back mismatch.');
            });
            $this->fail('The failure is rethrown.');
        } catch (RuntimeException $exception) {
            $this->assertSame('Read-back mismatch.', $exception->getMessage());
        }

        $this->assertSame("before\n", File::get($existing));
        $this->assertFileDoesNotExist($created);
        $this->assertDatabaseCount('test_cells', 0);
    }
}
