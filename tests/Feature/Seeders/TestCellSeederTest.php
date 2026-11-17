<?php

declare(strict_types=1);

namespace Tests\Feature\Seeders;

use App\Models\PauseCreative;
use App\Models\TestCell;
use App\Support\PauseCreativeCsv;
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
        $pause = PauseCreative::factory()->create(['key' => 'filler', 'label' => 'Filler brand', 'image_file' => 'filler.png']);
        TestCell::factory()->for($pause)->create(['key' => 'control', 'label' => 'Control']);
        TestCell::factory()->for($pause)->create(['key' => 'A', 'label' => 'Exposed']);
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
    }

    public function test_missing_files_leave_test_cells_unchanged(): void
    {
        $cell = TestCell::factory()->create();

        $this->seed(TestCellSeeder::class);

        $this->assertModelExists($cell);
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
        ];
    }

    /**
     * @param  list<string>  $rows
     */
    #[DataProvider('invalidRows')]
    public function test_invalid_row_fails_with_its_file_and_line_without_changing_test_cells(string $fileName, array $rows, string $message): void
    {
        $existing = TestCell::factory()->create();
        $this->putImage('filler.png');
        $this->writeCsv(PauseCreativeCsv::FileName, PauseCreativeCsv::Columns, ['filler,Filler,filler.png,#000000']);
        $this->writeCsv(TestCellCsv::FileName, TestCellCsv::Columns, ['A,One,filler', 'B,Two,filler']);
        $columns = [
            PauseCreativeCsv::FileName => PauseCreativeCsv::Columns,
            TestCellCsv::FileName => TestCellCsv::Columns,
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

    public function test_a_pause_creative_in_use_by_a_test_cell_cannot_be_deleted(): void
    {
        $cell = TestCell::factory()->create();

        $this->expectException(QueryException::class);

        $cell->pauseCreative->delete();
    }

    /**
     * @return list<array{string, string, string}>
     */
    private function snapshot(): array
    {
        return TestCell::query()
            ->with('pauseCreative')
            ->orderBy('key')
            ->get()
            ->map(fn (TestCell $cell): array => [
                $cell->key,
                $cell->label,
                $cell->pauseCreative->key,
            ])
            ->all();
    }

    private function writeAll(): void
    {
        app(PauseCreativeCsv::class)->write();
        app(TestCellCsv::class)->write();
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
