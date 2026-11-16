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

    public function test_the_lock_is_held_from_the_snapshot_until_a_failed_save_restores_its_files(): void
    {
        $file = $this->seedFile("before\n");

        try {
            SeedFiles::transaction([$file], function () use ($file): void {
                File::put($file, "after\n");
                $this->assertFalse($this->otherProcessCanLock());

                throw new RuntimeException('Read-back mismatch.');
            });
        } catch (RuntimeException) {
        }

        $this->assertSame("before\n", File::get($file));
        $this->assertTrue($this->otherProcessCanLock());
    }

    public function test_a_save_waits_for_another_save_and_gives_up_without_touching_files(): void
    {
        config(['dev.seed_lock_timeout_seconds' => 0]);
        $file = $this->seedFile("other save\n");
        $otherSave = fopen(SeedFiles::lockPath(), 'c');
        flock($otherSave, LOCK_EX);

        try {
            SeedFiles::transaction([$file], function () use ($file): void {
                File::put($file, "this save\n");
            });
            $this->fail('The save waits for the lock.');
        } catch (RuntimeException $exception) {
            $this->assertSame('Another setup save is still running, so nothing was saved. Try again.', $exception->getMessage());
        } finally {
            flock($otherSave, LOCK_UN);
            fclose($otherSave);
        }

        $this->assertSame("other save\n", File::get($file));
    }

    private function seedFile(string $contents): string
    {
        $directory = (string) config('dev.seed_data_path');
        File::ensureDirectoryExists($directory);
        File::put("{$directory}/seed.csv", $contents);

        return "{$directory}/seed.csv";
    }

    /**
     * flock() locks belong to an open file, so a second handle in this process contends like another process would.
     */
    private function otherProcessCanLock(): bool
    {
        $handle = fopen(SeedFiles::lockPath(), 'c');
        $locked = flock($handle, LOCK_EX | LOCK_NB);

        if ($locked) {
            flock($handle, LOCK_UN);
        }

        fclose($handle);

        return $locked;
    }
}
