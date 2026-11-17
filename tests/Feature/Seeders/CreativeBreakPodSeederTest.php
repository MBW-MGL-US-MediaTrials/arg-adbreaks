<?php

declare(strict_types=1);

namespace Tests\Feature\Seeders;

use App\Models\CreativeBreakPod;
use App\Models\CreativePod;
use App\Models\MediaAsset;
use App\Support\CreativeBreakPodCsv;
use App\Support\CreativePodCreativeCsv;
use App\Support\CreativePodCsv;
use Database\Seeders\CreativeBreakPodSeeder;
use Database\Seeders\CreativePodSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Tests\TestCase;

class CreativeBreakPodSeederTest extends TestCase
{
    use RefreshDatabase;

    private const string PodA = '01m7nr164hzey0dze45637s3nh';

    private const string PodB = '01m7nr164m77phfgphx08avvc9';

    public function test_seeders_restore_assignments_after_rebuilding_the_pods_they_use(): void
    {
        $content = MediaAsset::factory()->content()->create(['vimeo_video_id' => 500]);
        $creative = MediaAsset::factory()->creative()->create(['vimeo_video_id' => 100]);
        $preRoll = CreativePod::factory()->create(['key' => self::PodA]);
        $midRoll = CreativePod::factory()->create(['key' => self::PodB]);
        $preRoll->podCreatives()->create(['sort_order' => 1, 'creative_id' => $creative->id]);
        $midRoll->podCreatives()->create(['sort_order' => 1, 'creative_id' => $creative->id]);
        CreativeBreakPod::factory()->create(['media_asset_id' => $content->id, 'break_position' => 1, 'sort_order' => 1, 'creative_pod_id' => $preRoll->id]);
        CreativeBreakPod::factory()->create(['media_asset_id' => $content->id, 'break_position' => 3, 'sort_order' => 1, 'creative_pod_id' => $midRoll->id]);
        CreativeBreakPod::factory()->create(['media_asset_id' => $content->id, 'break_position' => 3, 'sort_order' => 2, 'creative_pod_id' => $preRoll->id]);
        app(CreativePodCsv::class)->write();
        app(CreativePodCreativeCsv::class)->write();
        app(CreativeBreakPodCsv::class)->write();
        $expected = $this->snapshot();

        $this->seed([CreativePodSeeder::class, CreativeBreakPodSeeder::class]);
        $this->seed([CreativePodSeeder::class, CreativeBreakPodSeeder::class]);

        $this->assertSame([[500, 1, 1, self::PodA], [500, 3, 1, self::PodB], [500, 3, 2, self::PodA]], $expected);
        $this->assertSame($expected, $this->snapshot());
    }

    public function test_missing_file_leaves_assignments_unchanged(): void
    {
        $assignment = CreativeBreakPod::factory()->create();

        $this->seed(CreativeBreakPodSeeder::class);

        $this->assertModelExists($assignment);
    }

    /**
     * @return array<string, array{list<string>, string}>
     */
    public static function invalidRows(): array
    {
        $podA = self::PodA;

        return [
            'pod key not a ULID' => [['500,1,1,pre-roll'], 'line 2: creative_pod_key must be a lowercase ULID.'],
            'zero break position' => [["500,0,1,{$podA}"], 'line 2: break_position must be a positive whole number.'],
            'sort order gap' => [["500,1,1,{$podA}", "500,1,3,{$podA}"], 'line 3: Vimeo video 500 must continue break 1 at sort_order 2 or start a later break at sort_order 1.'],
            'positions out of order' => [["500,2,1,{$podA}", "500,1,1,{$podA}"], 'line 3: Vimeo video 500 must continue break 2 at sort_order 2 or start a later break at sort_order 1.'],
            'rows split apart' => [["500,1,1,{$podA}", "600,1,1,{$podA}", "500,2,1,{$podA}"], 'line 4: rows for Vimeo video 500 must be listed together.'],
            'unknown pod' => [['500,1,1,01m7nr164v5wcpg320647293np'], 'line 2: Creative pod 01m7nr164v5wcpg320647293np is not in '.CreativePodCsv::FileName.'.'],
            'unknown video' => [["999,1,1,{$podA}"], 'line 2: Vimeo video 999 is not in the catalog.'],
            'Creative, not Content' => [["100,1,1,{$podA}"], 'line 2: Vimeo video 100 is not Content.'],
        ];
    }

    /**
     * @param  list<string>  $rows
     */
    #[DataProvider('invalidRows')]
    public function test_invalid_row_fails_with_its_file_and_line_without_changing_assignments(array $rows, string $message): void
    {
        MediaAsset::factory()->content()->create(['vimeo_video_id' => 500]);
        MediaAsset::factory()->content()->create(['vimeo_video_id' => 600]);
        MediaAsset::factory()->creative()->create(['vimeo_video_id' => 100]);
        CreativePod::factory()->create(['key' => self::PodA]);
        $existing = CreativeBreakPod::factory()->create();
        File::ensureDirectoryExists($this->seedDataPath);
        File::put($this->seedDataPath.'/'.CreativeBreakPodCsv::FileName, implode(',', CreativeBreakPodCsv::Columns)."\n".implode("\n", $rows)."\n");

        try {
            $this->seed(CreativeBreakPodSeeder::class);
            $this->fail('An invalid break pod file must not seed.');
        } catch (RuntimeException $exception) {
            $this->assertSame(CreativeBreakPodCsv::FileName." {$message}", $exception->getMessage());
        }

        $this->assertModelExists($existing);
        $this->assertDatabaseCount('creative_break_pods', 1);
    }

    /**
     * @return list<array{int, int, int, string}>
     */
    private function snapshot(): array
    {
        return CreativeBreakPod::query()
            ->with(['content', 'creativePod'])
            ->orderBy('media_asset_id')
            ->orderBy('break_position')
            ->orderBy('sort_order')
            ->get()
            ->map(fn (CreativeBreakPod $row): array => [(int) $row->content->vimeo_video_id, $row->break_position, $row->sort_order, $row->creativePod->key])
            ->all();
    }
}
