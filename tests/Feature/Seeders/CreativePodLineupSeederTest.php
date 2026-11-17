<?php

declare(strict_types=1);

namespace Tests\Feature\Seeders;

use App\Models\CreativePod;
use App\Models\CreativePodLineup;
use App\Models\CreativePodLineupPod;
use App\Models\MediaAsset;
use App\Models\TestCell;
use App\Support\CreativePodCreativeCsv;
use App\Support\CreativePodCsv;
use App\Support\CreativePodLineupCsv;
use App\Support\CreativePodLineupPodCsv;
use App\Support\PauseCreativeCsv;
use App\Support\TestCellCsv;
use Database\Seeders\CreativePodLineupSeeder;
use Database\Seeders\CreativePodSeeder;
use Database\Seeders\TestCellSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Tests\TestCase;

class CreativePodLineupSeederTest extends TestCase
{
    use RefreshDatabase;

    private const string PodA = '01m7nr164hzey0dze45637s3nh';

    private const string PodB = '01m7nr164m77phfgphx08avvc9';

    private const string Lineup = '01m7nv0594c8p5tqp7a15dzw9c';

    public function test_seeders_restore_lineups_and_the_test_cells_using_them_after_rebuilding_pods(): void
    {
        $creative = MediaAsset::factory()->creative()->create(['vimeo_video_id' => 100]);
        $preRoll = CreativePod::factory()->create(['key' => self::PodA]);
        $midRoll = CreativePod::factory()->create(['key' => self::PodB]);
        $preRoll->podCreatives()->create(['sort_order' => 1, 'creative_id' => $creative->id]);
        $midRoll->podCreatives()->create(['sort_order' => 1, 'creative_id' => $creative->id]);
        $lineup = CreativePodLineup::factory()->create(['key' => self::Lineup, 'description' => 'Study rotation']);
        CreativePodLineupPod::factory()->create(['creative_pod_lineup_id' => $lineup->id, 'break_position' => 1, 'sort_order' => 1, 'creative_pod_id' => $preRoll->id]);
        CreativePodLineupPod::factory()->create(['creative_pod_lineup_id' => $lineup->id, 'break_position' => 3, 'sort_order' => 1, 'creative_pod_id' => $midRoll->id]);
        CreativePodLineupPod::factory()->create(['creative_pod_lineup_id' => $lineup->id, 'break_position' => 3, 'sort_order' => 2, 'creative_pod_id' => $preRoll->id]);
        $cell = TestCell::factory()->for($lineup, 'lineup')->create(['key' => 'cell-a']);
        $pauseImage = app(PauseCreativeCsv::class)->imagePath($cell->pauseCreative->image_file);
        File::ensureDirectoryExists(dirname($pauseImage));
        File::put($pauseImage, 'image bytes');

        foreach ([CreativePodCsv::class, CreativePodCreativeCsv::class, CreativePodLineupCsv::class, CreativePodLineupPodCsv::class, PauseCreativeCsv::class, TestCellCsv::class] as $csv) {
            app($csv)->write();
        }

        $this->seed([CreativePodSeeder::class, CreativePodLineupSeeder::class, TestCellSeeder::class]);
        $this->seed([CreativePodSeeder::class, CreativePodLineupSeeder::class, TestCellSeeder::class]);

        $this->assertSame([[self::Lineup, 1, 1, self::PodA], [self::Lineup, 3, 1, self::PodB], [self::Lineup, 3, 2, self::PodA]], $this->snapshot());
        $this->assertSame('Study rotation', CreativePodLineup::query()->sole()->description);
        $this->assertSame(self::Lineup, TestCell::query()->sole()->lineup->key);
    }

    public function test_missing_files_leave_lineups_unchanged(): void
    {
        $placement = CreativePodLineupPod::factory()->create();

        $this->seed(CreativePodLineupSeeder::class);

        $this->assertModelExists($placement);
    }

    /**
     * @return array<string, array{string, list<string>, string}>
     */
    public static function invalidRows(): array
    {
        $podA = self::PodA;
        $lineup = self::Lineup;
        $other = '01m7nv0594c8p5tqp7a15dzw9d';

        return [
            'lineup key not a ULID' => [CreativePodLineupCsv::FileName, ['study,Study'], 'line 2: key must be a lowercase ULID.'],
            'blank description' => [CreativePodLineupCsv::FileName, ["{$lineup},\" \""], 'line 2: description must not be blank.'],
            'duplicate description' => [CreativePodLineupCsv::FileName, ["{$lineup},Study", "{$other},STUDY"], 'line 3: description STUDY is listed more than once.'],
            'pod key not a ULID' => [CreativePodLineupPodCsv::FileName, ["{$lineup},1,1,pre-roll"], 'line 2: creative_pod_key must be a lowercase ULID.'],
            'zero break position' => [CreativePodLineupPodCsv::FileName, ["{$lineup},0,1,{$podA}"], 'line 2: break_position must be a positive whole number.'],
            'sort order gap' => [CreativePodLineupPodCsv::FileName, ["{$lineup},1,1,{$podA}", "{$lineup},1,3,{$podA}"], "line 3: lineup {$lineup} must continue break 1 at sort_order 2 or start a later break at sort_order 1."],
            'rows split apart' => [CreativePodLineupPodCsv::FileName, ["{$lineup},1,1,{$podA}", "{$other},1,1,{$podA}", "{$lineup},2,1,{$podA}"], "line 4: rows for lineup {$lineup} must be listed together."],
            'unknown lineup' => [CreativePodLineupPodCsv::FileName, ["{$other},1,1,{$podA}"], "line 2: Creative pod lineup {$other} is not in ".CreativePodLineupCsv::FileName.'.'],
            'unknown pod' => [CreativePodLineupPodCsv::FileName, ["{$lineup},1,1,01m7nr164v5wcpg320647293np"], 'line 2: Creative pod 01m7nr164v5wcpg320647293np is not in '.CreativePodCsv::FileName.'.'],
        ];
    }

    /**
     * @param  list<string>  $rows
     */
    #[DataProvider('invalidRows')]
    public function test_invalid_row_fails_with_its_file_and_line_without_changing_lineups(string $fileName, array $rows, string $message): void
    {
        CreativePod::factory()->create(['key' => self::PodA]);
        $existing = CreativePodLineupPod::factory()->create();
        $this->writeCsv(CreativePodLineupCsv::FileName, CreativePodLineupCsv::Columns, [self::Lineup.',Study']);
        $this->writeCsv(CreativePodLineupPodCsv::FileName, CreativePodLineupPodCsv::Columns, []);
        $columns = [
            CreativePodLineupCsv::FileName => CreativePodLineupCsv::Columns,
            CreativePodLineupPodCsv::FileName => CreativePodLineupPodCsv::Columns,
        ][$fileName];
        $this->writeCsv($fileName, $columns, $rows);

        try {
            $this->seed(CreativePodLineupSeeder::class);
            $this->fail('An invalid lineup file must not seed.');
        } catch (RuntimeException $exception) {
            $this->assertSame("{$fileName} {$message}", $exception->getMessage());
        }

        $this->assertModelExists($existing);
        $this->assertDatabaseCount('creative_pod_lineup_pods', 1);
    }

    /**
     * @return list<array{string, int, int, string}>
     */
    private function snapshot(): array
    {
        return CreativePodLineupPod::query()
            ->with(['lineup', 'creativePod'])
            ->orderBy('break_position')
            ->orderBy('sort_order')
            ->get()
            ->map(fn (CreativePodLineupPod $row): array => [$row->lineup->key, $row->break_position, $row->sort_order, $row->creativePod->key])
            ->all();
    }

    /**
     * @param  list<string>  $columns
     * @param  list<string>  $rows
     */
    private function writeCsv(string $fileName, array $columns, array $rows): void
    {
        File::ensureDirectoryExists($this->seedDataPath);
        File::put($this->seedDataPath.'/'.$fileName, implode(',', $columns)."\n".implode("\n", $rows).($rows === [] ? '' : "\n"));
    }
}
