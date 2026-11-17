<?php

declare(strict_types=1);

namespace Tests\Feature\Seeders;

use App\Models\MediaAsset;
use App\Models\PauseCreative;
use App\Models\TestCell;
use App\Models\TestCellBreakCreative;
use App\Support\PauseCreativeCsv;
use App\Support\TestCellBreakCreativeCsv;
use App\Support\TestCellCsv;
use Database\Seeders\TestCellSeeder;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Tests\TestCase;

class TestCellSeederTest extends TestCase
{
    use RefreshDatabase;

    public function test_seeder_restores_the_test_cells_written_by_the_dev_tools(): void
    {
        $first = MediaAsset::factory()->creative()->create(['vimeo_video_id' => 100]);
        $second = MediaAsset::factory()->creative()->create(['vimeo_video_id' => 200]);
        $pause = PauseCreative::factory()->create(['key' => 'filler', 'label' => 'Filler brand', 'image_file' => 'filler.png']);
        $control = TestCell::factory()->for($pause)->create(['key' => 'control', 'label' => 'Control']);
        $exposed = TestCell::factory()->for($pause)->create(['key' => 'A', 'label' => 'Exposed']);
        $this->lineup($control, [1 => [$first], 2 => [$first, $first]]);
        $this->lineup($exposed, [1 => [$second, $first]]);
        $this->putImage('filler.png');
        $expected = $this->snapshot();
        $this->writeAll();
        TestCell::query()->delete();
        PauseCreative::query()->delete();

        $this->seed(TestCellSeeder::class);
        $this->seed(TestCellSeeder::class);

        $this->assertSame($expected, $this->snapshot());
        $this->assertSame("key,label,image_file,fill_color\nfiller,\"Filler brand\",filler.png,#091125\n", File::get(app(PauseCreativeCsv::class)->path()));
        $this->assertSame("key,label,pause_creative_key\nA,Exposed,filler\ncontrol,Control,filler\n", File::get(app(TestCellCsv::class)->path()));
        $this->assertSame(
            "test_cell_key,break_position,sort_order,vimeo_video_id\nA,1,1,200\nA,1,2,100\ncontrol,1,1,100\ncontrol,2,1,100\ncontrol,2,2,100\n",
            File::get(app(TestCellBreakCreativeCsv::class)->path()),
        );
    }

    public function test_missing_files_leave_test_cells_unchanged(): void
    {
        $breakCreative = TestCellBreakCreative::factory()->create();

        $this->seed(TestCellSeeder::class);

        $this->assertModelExists($breakCreative);
    }

    /**
     * @return array<string, array{string, list<string>, string}>
     */
    public static function invalidRows(): array
    {
        return [
            'pause key with an ad word' => [PauseCreativeCsv::FileName, ['brand-ad,Brand,brand-ad.png,#000000'], 'line 2: key brand-ad contains a word that ad blockers match on.'],
            'pause image named for another key' => [PauseCreativeCsv::FileName, ['filler,Filler,other.png,#000000'], 'line 2: image_file must be filler with one of the extensions jpg, png, webp.'],
            'fill colour not hex' => [PauseCreativeCsv::FileName, ['filler,Filler,filler.png,navy'], 'line 2: fill_color must be a lowercase hex colour such as #091125.'],
            'pause image not committed' => [PauseCreativeCsv::FileName, ['filler,Filler,filler.png,#000000', 'spare,Spare,spare.jpg,#000000'], 'line 3: image spare.jpg is not in the resources/images/pause-creatives folder.'],
            'cell key too long' => [TestCellCsv::FileName, [str_repeat('x', 33).',Long,filler'], 'line 2: key must be letters, digits, - and _, up to 32 characters.'],
            'duplicate cell key' => [TestCellCsv::FileName, ['A,One,filler', 'a,Two,filler'], 'line 3: key a is listed more than once.'],
            'unknown pause Creative' => [TestCellCsv::FileName, ['A,One,missing'], 'line 2: pause Creative missing is not in '.PauseCreativeCsv::FileName.'.'],
            'position gap' => [TestCellBreakCreativeCsv::FileName, ['A,1,1,300', 'A,3,1,300'], 'line 3: test cell A must continue break 1 at sort_order 2 or start break 2 at sort_order 1.'],
            'sort order gap' => [TestCellBreakCreativeCsv::FileName, ['A,1,2,300'], 'line 2: test cell A must start at break_position 1, sort_order 1.'],
            'rows split apart' => [TestCellBreakCreativeCsv::FileName, ['A,1,1,300', 'B,1,1,300', 'A,2,1,300'], 'line 4: rows for test cell A must be listed together.'],
            'unknown test cell' => [TestCellBreakCreativeCsv::FileName, ['Z,1,1,300'], 'line 2: test cell Z is not in '.TestCellCsv::FileName.'.'],
            'unknown video' => [TestCellBreakCreativeCsv::FileName, ['A,1,1,999'], 'line 2: Vimeo video 999 is not in the catalog.'],
            'Content, not Creative' => [TestCellBreakCreativeCsv::FileName, ['A,1,1,400'], 'line 2: Vimeo video 400 is not Creative.'],
        ];
    }

    /**
     * @param  list<string>  $rows
     */
    #[DataProvider('invalidRows')]
    public function test_invalid_row_fails_with_its_file_and_line_without_changing_test_cells(string $fileName, array $rows, string $message): void
    {
        MediaAsset::factory()->creative()->create(['vimeo_video_id' => 300]);
        MediaAsset::factory()->content()->create(['vimeo_video_id' => 400]);
        $existing = TestCellBreakCreative::factory()->create();
        $this->putImage('filler.png');
        $this->writeCsv(PauseCreativeCsv::FileName, PauseCreativeCsv::Columns, ['filler,Filler,filler.png,#000000']);
        $this->writeCsv(TestCellCsv::FileName, TestCellCsv::Columns, ['A,One,filler', 'B,Two,filler']);
        $this->writeCsv(TestCellBreakCreativeCsv::FileName, TestCellBreakCreativeCsv::Columns, []);
        $columns = [
            PauseCreativeCsv::FileName => PauseCreativeCsv::Columns,
            TestCellCsv::FileName => TestCellCsv::Columns,
            TestCellBreakCreativeCsv::FileName => TestCellBreakCreativeCsv::Columns,
        ][$fileName];
        $this->writeCsv($fileName, $columns, $rows);

        try {
            $this->seed(TestCellSeeder::class);
            $this->fail('An invalid test cell file must not seed.');
        } catch (RuntimeException $exception) {
            $this->assertSame("{$fileName} {$message}", $exception->getMessage());
        }

        $this->assertModelExists($existing);
        $this->assertDatabaseCount('test_cells', 1);
    }

    public function test_a_break_position_cannot_hold_two_creatives_at_the_same_sort_order(): void
    {
        $breakCreative = TestCellBreakCreative::factory()->create();

        $this->expectException(QueryException::class);

        TestCellBreakCreative::factory()->create([
            'test_cell_id' => $breakCreative->test_cell_id,
            'break_position' => $breakCreative->break_position,
            'sort_order' => $breakCreative->sort_order,
        ]);
    }

    public function test_a_pause_creative_in_use_by_a_test_cell_cannot_be_deleted(): void
    {
        $cell = TestCell::factory()->create();

        $this->expectException(QueryException::class);

        $cell->pauseCreative->delete();
    }

    /**
     * @param  array<int, list<MediaAsset>>  $positions
     */
    private function lineup(TestCell $cell, array $positions): void
    {
        foreach ($positions as $position => $creatives) {
            foreach ($creatives as $index => $creative) {
                TestCellBreakCreative::factory()->for($cell)->create([
                    'break_position' => $position,
                    'sort_order' => $index + 1,
                    'creative_id' => $creative->id,
                ]);
            }
        }
    }

    /**
     * @return list<array{string, string, string, list<array{int, int, int}>}>
     */
    private function snapshot(): array
    {
        return TestCell::query()
            ->with(['pauseCreative', 'breakCreatives.creative'])
            ->orderBy('key')
            ->get()
            ->map(fn (TestCell $cell): array => [
                $cell->key,
                $cell->label,
                $cell->pauseCreative->key,
                $cell->breakCreatives->map(fn (TestCellBreakCreative $row): array => [$row->break_position, $row->sort_order, $row->creative->vimeo_video_id])->all(),
            ])
            ->all();
    }

    private function writeAll(): void
    {
        app(PauseCreativeCsv::class)->write();
        app(TestCellCsv::class)->write();
        app(TestCellBreakCreativeCsv::class)->write();
    }

    private function putImage(string $fileName): void
    {
        $path = app(PauseCreativeCsv::class)->imagePath($fileName);
        File::ensureDirectoryExists(dirname($path));
        File::put($path, 'image bytes');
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
