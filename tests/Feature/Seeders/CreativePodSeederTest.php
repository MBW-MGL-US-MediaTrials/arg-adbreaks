<?php

declare(strict_types=1);

namespace Tests\Feature\Seeders;

use App\Models\CreativeBreakPod;
use App\Models\CreativePod;
use App\Models\CreativePodCreative;
use App\Models\MediaAsset;
use App\Support\CreativeBreakPodCsv;
use App\Support\CreativePodCreativeCsv;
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

    private const string PodA = '01m7nr164hzey0dze45637s3nh';

    private const string PodB = '01m7nr164m77phfgphx08avvc9';

    public function test_seeder_restores_the_pods_written_by_the_dev_tools(): void
    {
        $first = MediaAsset::factory()->creative()->create(['vimeo_video_id' => 100]);
        $second = MediaAsset::factory()->creative()->create(['vimeo_video_id' => 200]);
        $preRoll = CreativePod::factory()->create(['key' => self::PodA, 'description' => 'Pre-roll']);
        $midRoll = CreativePod::factory()->create(['key' => self::PodB, 'description' => 'Mid-roll 1']);
        $preRoll->podCreatives()->createMany([['sort_order' => 1, 'creative_id' => $second->id], ['sort_order' => 2, 'creative_id' => $first->id]]);
        $midRoll->podCreatives()->create(['sort_order' => 1, 'creative_id' => $first->id]);
        $expected = $this->snapshot();
        app(CreativePodCsv::class)->write();
        app(CreativePodCreativeCsv::class)->write();
        CreativePod::query()->delete();

        $this->seed(CreativePodSeeder::class);
        $this->seed(CreativePodSeeder::class);

        $this->assertSame($expected, $this->snapshot());
        $this->assertSame('key,description'."\n".self::PodA.",Pre-roll\n".self::PodB.",\"Mid-roll 1\"\n", File::get(app(CreativePodCsv::class)->path()));
        $this->assertSame(
            'creative_pod_key,sort_order,vimeo_video_id'."\n".self::PodA.",1,200\n".self::PodA.",2,100\n".self::PodB.",1,100\n",
            File::get(app(CreativePodCreativeCsv::class)->path()),
        );
    }

    public function test_committed_pods_restore_in_play_order(): void
    {
        foreach ([1247738307, 1247738315, 1247738327, 1247738348, 1247738349, 1247738351, 1247738362, 1247738416, 1247738417, 1247738421] as $videoId) {
            MediaAsset::factory()->creative()->create(['vimeo_video_id' => $videoId]);
        }

        File::ensureDirectoryExists($this->seedDataPath);

        foreach ([CreativePodCsv::FileName, CreativePodCreativeCsv::FileName] as $fileName) {
            File::copy(database_path("seeders/data/{$fileName}"), "{$this->seedDataPath}/{$fileName}");
        }

        $this->seed(CreativePodSeeder::class);

        $this->assertSame([
            ['Pre-roll', [1247738307, 1247738362]],
            ['Mid-roll 1', [1247738348]],
            ['Mid-roll 2', [1247738351, 1247738417, 1247738327]],
            ['Mid-roll 3', [1247738416, 1247738421]],
            ['Mid-roll 4', [1247738349, 1247738315]],
        ], array_map(fn (array $pod): array => [$pod[1], $pod[2]], $this->snapshot()));
    }

    public function test_missing_files_leave_pods_unchanged(): void
    {
        $podCreative = CreativePodCreative::factory()->create();

        $this->seed(CreativePodSeeder::class);

        $this->assertModelExists($podCreative);
    }

    public function test_missing_break_pod_file_blocks_rebuild_when_assignments_exist(): void
    {
        $content = MediaAsset::factory()->content()->create(['vimeo_video_id' => 500]);
        $creative = MediaAsset::factory()->creative()->create(['vimeo_video_id' => 300]);
        $pod = CreativePod::factory()->create(['key' => self::PodA]);
        $pod->podCreatives()->create(['sort_order' => 1, 'creative_id' => $creative->id]);
        $assignment = CreativeBreakPod::factory()->create([
            'media_asset_id' => $content->id,
            'break_position' => 1,
            'sort_order' => 1,
            'creative_pod_id' => $pod->id,
        ]);
        $this->writeCsv(CreativePodCsv::FileName, CreativePodCsv::Columns, [self::PodA.',Pre-roll']);
        $this->writeCsv(CreativePodCreativeCsv::FileName, CreativePodCreativeCsv::Columns, [self::PodA.',1,300']);

        try {
            $this->seed(CreativePodSeeder::class);
            $this->fail('Creative pod rebuild must fail when break assignments exist without '.CreativeBreakPodCsv::FileName.'.');
        } catch (RuntimeException $exception) {
            $this->assertSame('Cannot rebuild Creative pods while break pod assignments exist: missing '.CreativeBreakPodCsv::FileName.'.', $exception->getMessage());
        }

        $this->assertModelExists($assignment);
        $this->assertDatabaseCount('creative_break_pods', 1);
        $this->assertDatabaseCount('creative_pods', 1);
    }

    public function test_invalid_break_pod_file_fails_before_rebuild_changes_anything(): void
    {
        $content = MediaAsset::factory()->content()->create(['vimeo_video_id' => 500]);
        $creative = MediaAsset::factory()->creative()->create(['vimeo_video_id' => 300]);
        $pod = CreativePod::factory()->create(['key' => self::PodA]);
        $pod->podCreatives()->create(['sort_order' => 1, 'creative_id' => $creative->id]);
        $assignment = CreativeBreakPod::factory()->create([
            'media_asset_id' => $content->id,
            'break_position' => 1,
            'sort_order' => 1,
            'creative_pod_id' => $pod->id,
        ]);
        $this->writeCsv(CreativePodCsv::FileName, CreativePodCsv::Columns, [self::PodA.',Pre-roll']);
        $this->writeCsv(CreativePodCreativeCsv::FileName, CreativePodCreativeCsv::Columns, [self::PodA.',1,300']);
        $this->writeCsv(CreativeBreakPodCsv::FileName, CreativeBreakPodCsv::Columns, ['500,1,1,01m7nr164v5wcpg320647293np']);

        try {
            $this->seed(CreativePodSeeder::class);
            $this->fail('Invalid break pod rows must fail before pod rebuild changes are committed.');
        } catch (RuntimeException $exception) {
            $this->assertSame(CreativeBreakPodCsv::FileName.' line 2: Creative pod 01m7nr164v5wcpg320647293np is not in '.CreativePodCsv::FileName.'.', $exception->getMessage());
        }

        $this->assertModelExists($assignment);
        $this->assertDatabaseCount('creative_break_pods', 1);
        $this->assertDatabaseCount('creative_pods', 1);
    }

    /**
     * @return array<string, array{string, list<string>, string}>
     */
    public static function invalidRows(): array
    {
        $podA = self::PodA;
        $podB = self::PodB;

        return [
            'key not a ULID' => [CreativePodCsv::FileName, ['pre-roll,Pre-roll'], 'line 2: key must be a lowercase ULID.'],
            'uppercase key' => [CreativePodCsv::FileName, [strtoupper($podA).',Pre-roll'], 'line 2: key must be a lowercase ULID.'],
            'duplicate description' => [CreativePodCsv::FileName, ["{$podA},Pre-roll", "{$podB},pre-roll"], 'line 3: description pre-roll is listed more than once.'],
            'pod without Creatives' => [CreativePodCsv::FileName, ["{$podA},Pre-roll", "{$podB},Mid-roll", '01m7nr164v5wcpg320647293np,Spare'], 'line 4: Creative pod 01m7nr164v5wcpg320647293np has no Creatives in '.CreativePodCreativeCsv::FileName.'.'],
            'sort order gap' => [CreativePodCreativeCsv::FileName, ["{$podA},1,300", "{$podA},3,300"], "line 3: Creative pod {$podA} must continue at sort_order 2."],
            'rows split apart' => [CreativePodCreativeCsv::FileName, ["{$podA},1,300", "{$podB},1,300", "{$podA},2,300"], "line 4: rows for Creative pod {$podA} must be listed together."],
            'unknown pod' => [CreativePodCreativeCsv::FileName, ['01m7nr164v5wcpg320647293np,1,300'], 'line 2: Creative pod 01m7nr164v5wcpg320647293np is not in '.CreativePodCsv::FileName.'.'],
            'unknown video' => [CreativePodCreativeCsv::FileName, ["{$podA},1,999"], 'line 2: Vimeo video 999 is not in the catalog.'],
            'Content, not Creative' => [CreativePodCreativeCsv::FileName, ["{$podA},1,400"], 'line 2: Vimeo video 400 is not Creative.'],
        ];
    }

    /**
     * @param  list<string>  $rows
     */
    #[DataProvider('invalidRows')]
    public function test_invalid_row_fails_with_its_file_and_line_without_changing_pods(string $fileName, array $rows, string $message): void
    {
        MediaAsset::factory()->creative()->create(['vimeo_video_id' => 300]);
        MediaAsset::factory()->content()->create(['vimeo_video_id' => 400]);
        $existing = CreativePodCreative::factory()->create();
        $this->writeCsv(CreativePodCsv::FileName, CreativePodCsv::Columns, [self::PodA.',Pre-roll', self::PodB.',"Mid-roll 1"']);
        $this->writeCsv(CreativePodCreativeCsv::FileName, CreativePodCreativeCsv::Columns, [self::PodA.',1,300', self::PodB.',1,300']);
        $columns = [CreativePodCsv::FileName => CreativePodCsv::Columns, CreativePodCreativeCsv::FileName => CreativePodCreativeCsv::Columns][$fileName];
        $this->writeCsv($fileName, $columns, $rows);

        try {
            $this->seed(CreativePodSeeder::class);
            $this->fail('An invalid Creative pod file must not seed.');
        } catch (RuntimeException $exception) {
            $this->assertSame("{$fileName} {$message}", $exception->getMessage());
        }

        $this->assertModelExists($existing);
        $this->assertDatabaseCount('creative_pods', 1);
    }

    /**
     * @return list<array{string, string, list<int>}>
     */
    private function snapshot(): array
    {
        return CreativePod::query()
            ->with('podCreatives.creative')
            ->orderBy('key')
            ->get()
            ->map(fn (CreativePod $pod): array => [
                $pod->key,
                $pod->description,
                $pod->podCreatives->map(fn (CreativePodCreative $row): int => (int) $row->creative->vimeo_video_id)->all(),
            ])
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
