<?php

declare(strict_types=1);

namespace Tests\Feature\Seeders;

use App\Models\CreativePod;
use App\Models\MediaAsset;
use App\Support\CreativePodCsv;
use Database\Seeders\CreativePodSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Tests\TestCase;

class CreativePodSeederTest extends TestCase
{
    use RefreshDatabase;

    public function test_seeder_restores_the_pods_written_by_the_dev_tools(): void
    {
        $first = MediaAsset::factory()->content()->create(['vimeo_video_id' => 200, 'duration_seconds' => '1800.000']);
        $second = MediaAsset::factory()->content()->create(['vimeo_video_id' => 100, 'duration_seconds' => '900.000']);
        CreativePod::factory()->for($first)->create(['position' => 1, 'at_seconds' => '600.040']);
        CreativePod::factory()->for($first)->create(['position' => 2, 'at_seconds' => '1200.000']);
        CreativePod::factory()->for($second)->create(['position' => 1, 'at_seconds' => '450.500']);
        $expected = $this->podSnapshot();
        app(CreativePodCsv::class)->write();
        CreativePod::query()->delete();

        $this->seed(CreativePodSeeder::class);
        $this->seed(CreativePodSeeder::class);

        $this->assertSame($expected, $this->podSnapshot());
        $this->assertSame(
            "vimeo_video_id,position,at_seconds\n100,1,450.500\n200,1,600.040\n200,2,1200.000\n",
            File::get(app(CreativePodCsv::class)->path()),
        );
    }

    public function test_pods_missing_from_the_file_are_removed(): void
    {
        MediaAsset::factory()->content()->create(['vimeo_video_id' => 200, 'duration_seconds' => '1800.000']);
        CreativePod::factory()->create(['position' => 1, 'at_seconds' => '30.000']);
        $this->writeCsv(['200,1,600.000']);

        $this->seed(CreativePodSeeder::class);

        $this->assertSame([[200, 1, '600.000']], $this->podSnapshot());
    }

    public function test_missing_file_leaves_pods_unchanged(): void
    {
        $pod = CreativePod::factory()->create();

        $this->seed(CreativePodSeeder::class);

        $this->assertModelExists($pod);
    }

    /**
     * @return array<string, array{list<string>, string}>
     */
    public static function invalidRows(): array
    {
        return [
            'position gap' => [['200,1,10', '200,3,20'], 'line 3: Vimeo video 200 position must be 2, found 3.'],
            'not later than the previous pod' => [['200,1,10.5', '200,2,10.500'], 'line 3: Vimeo video 200 pod 2 must be later than pod 1.'],
            'rows split apart' => [['200,1,10', '300,1,10', '200,2,20'], 'line 4: rows for Vimeo video 200 must be listed together.'],
            'too precise' => [['200,1,10.0001'], 'line 2: at_seconds must be a non-negative number with at most 3 decimal places.'],
            'unknown video' => [['999,1,10'], 'line 2: Vimeo video 999 is not in the catalog.'],
            'Creative, not Content' => [['300,1,10'], 'line 2: Vimeo video 300 is not Content.'],
            'after the end' => [['200,1,1800'], 'line 2: at_seconds 1800.000 must be before the end of Vimeo video 200 (1800.000 s).'],
        ];
    }

    /**
     * @param  list<string>  $rows
     */
    #[DataProvider('invalidRows')]
    public function test_invalid_row_fails_with_its_file_and_line_without_changing_pods(array $rows, string $message): void
    {
        $content = MediaAsset::factory()->content()->create(['vimeo_video_id' => 200, 'duration_seconds' => '1800.000']);
        MediaAsset::factory()->creative()->create(['vimeo_video_id' => 300]);
        $existing = CreativePod::factory()->for($content)->create(['position' => 1, 'at_seconds' => '5.000']);
        $this->writeCsv($rows);

        try {
            $this->seed(CreativePodSeeder::class);
            $this->fail('An invalid pod file must not seed.');
        } catch (RuntimeException $exception) {
            $this->assertSame(CreativePodCsv::FileName.' '.$message, $exception->getMessage());
        }

        $this->assertModelExists($existing);
        $this->assertDatabaseCount('creative_pods', 1);
    }

    /**
     * @return list<array{int, int, string}>
     */
    private function podSnapshot(): array
    {
        return CreativePod::query()
            ->with('mediaAsset')
            ->get()
            ->map(fn (CreativePod $pod): array => [$pod->mediaAsset->vimeo_video_id, $pod->position, $pod->at_seconds])
            ->sortBy(fn (array $pod): string => $pod[0].'-'.$pod[1])
            ->values()
            ->all();
    }

    /**
     * @param  list<string>  $rows
     */
    private function writeCsv(array $rows): void
    {
        File::ensureDirectoryExists($this->seedDataPath);
        File::put(
            $this->seedDataPath.'/'.CreativePodCsv::FileName,
            implode(',', CreativePodCsv::Columns)."\n".implode("\n", $rows)."\n",
        );
    }
}
